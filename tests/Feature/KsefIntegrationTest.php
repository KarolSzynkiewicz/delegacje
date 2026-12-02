<?php

namespace Tests\Feature;

use App\Enums\ClientType;
use App\Models\Client;
use App\Models\Company;
use App\Models\KsefCredential;
use App\Models\KsefInvoice;
use App\Models\KsefSyncRun;
use App\Models\User;
use App\Services\Ksef\KsefInvoiceSyncService;
use App\Services\Ksef\KsefInvoiceXmlFetcher;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Concerns\MakesKsefCertificates;
use Tests\TestCase;

class KsefIntegrationTest extends TestCase
{
    use MakesKsefCertificates;
    use RefreshDatabase;

    private const API = 'https://api-test.ksef.mf.gov.pl/v2';

    private const NIP = '5265877635';

    protected function setUp(): void
    {
        parent::setUp();

        config(['ksef.auth_poll_interval_ms' => 100]);
    }

    public function test_full_certificate_login_stores_encrypted_tokens(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $credential = $this->credential($company, withTokens: false);
        $this->fakeAuthentication(statusSequence: [100, 200]);

        app(\App\Services\Ksef\KsefAuthenticator::class)->accessToken($credential);

        $credential->refresh();
        $this->assertSame(KsefCredential::STATUS_CONNECTED, $credential->status);
        $this->assertSame('access-jwt', $credential->access_token);
        $this->assertStringNotContainsString('access-jwt', DB::table('ksef_credentials')->value('access_token'));

        Http::assertSent(function (Request $request) {
            return str_ends_with($request->url(), '/auth/xades-signature')
                && str_contains($request->body(), '<Nip>'.self::NIP.'</Nip>')
                && str_contains($request->body(), '<Challenge>20250604-CR-461EA5B000-537A6BA15D-D7</Challenge>')
                && str_contains($request->body(), 'ds:SignatureValue');
        });
    }

    public function test_rejected_authentication_marks_credential_as_error(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $credential = $this->credential($company, withTokens: false);
        $this->fakeAuthentication(statusSequence: [415]);

        try {
            app(\App\Services\Ksef\KsefAuthenticator::class)->authenticate($credential);
            $this->fail('Oczekiwano wyjątku');
        } catch (\App\Exceptions\KsefException $e) {
            $this->assertStringContainsString('415', $e->getMessage());
        }

        $this->assertSame(KsefCredential::STATUS_ERROR, $credential->fresh()->status);
    }

    public function test_sync_pages_through_results_and_does_not_duplicate_on_rerun(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $this->credential($company);

        Http::fake([
            self::API.'/invoices/query/metadata*' => Http::sequence()
                ->push(['hasMore' => true, 'isTruncated' => false, 'invoices' => [$this->metadata('A'), $this->metadata('B')]])
                ->push(['hasMore' => false, 'isTruncated' => false, 'invoices' => [$this->metadata('C')]])
                ->push(['hasMore' => false, 'isTruncated' => false, 'invoices' => [$this->metadata('A'), $this->metadata('B'), $this->metadata('C'), $this->metadata('D')]]),
        ]);

        $sync = app(KsefInvoiceSyncService::class);
        $from = CarbonImmutable::parse('2026-10-01');
        $to = CarbonImmutable::parse('2026-10-31');

        $first = $sync->syncPeriod($company, $from, $to);
        $this->assertSame(KsefSyncRun::STATUS_SUCCESS, $first->status);
        $this->assertSame([3, 3, 0], [$first->found_count, $first->created_count, $first->existing_count]);

        $second = $sync->syncPeriod($company->fresh(), $from, $to);
        $this->assertSame([4, 1, 3], [$second->found_count, $second->created_count, $second->existing_count]);
        $this->assertSame(4, KsefInvoice::count());

        $invoice = KsefInvoice::firstWhere('ksef_number', $this->ksefNumber('A'));
        $this->assertSame('Warsztat A Sp. z o.o.', $invoice->seller_name);
        $this->assertSame('1230.00', $invoice->gross_amount);
        $this->assertSame(KsefInvoice::ROLE_BUYER, $invoice->subject_role);
        $this->assertSame(KsefInvoice::XML_PENDING, $invoice->xml_status);

        $counterparty = Client::query()->where('nip', '5555555555')->first();
        $this->assertNotNull($counterparty);
        $this->assertSame(ClientType::ServiceProvider, $counterparty->type);
        $this->assertSame('Warsztat A Sp. z o.o.', $counterparty->name);
        $this->assertSame(1, Client::query()->where('nip', '5555555555')->count());

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'pageOffset=1')
            && $r['subjectType'] === 'Subject2'
            && $r['dateRange']['dateType'] === 'Issue');
    }

    public function test_sync_does_not_overwrite_existing_counterparty(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $this->credential($company);
        $existing = Client::factory()->serviceProvider()->create([
            'name' => 'Ręcznie ustawiona nazwa',
            'nip' => '5555555555',
            'notes' => 'CRM',
        ]);

        Http::fake([
            self::API.'/invoices/query/metadata*' => Http::response([
                'hasMore' => false,
                'isTruncated' => false,
                'invoices' => [$this->metadata('A')],
            ]),
        ]);

        app(KsefInvoiceSyncService::class)->syncPeriod(
            $company,
            CarbonImmutable::parse('2026-10-01'),
            CarbonImmutable::parse('2026-10-31'),
        );

        $this->assertSame(1, Client::query()->where('nip', '5555555555')->count());
        $existing->refresh();
        $this->assertSame('Ręcznie ustawiona nazwa', $existing->name);
        $this->assertSame('CRM', $existing->notes);
    }

    public function test_long_period_is_split_into_windows_within_ksef_range_limit(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $this->credential($company);
        Http::fake([self::API.'/invoices/query/metadata*' => Http::response(['hasMore' => false, 'isTruncated' => false, 'invoices' => []])]);

        app(KsefInvoiceSyncService::class)->syncPeriod($company, CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-06-30'));

        $ranges = collect(Http::recorded())->map(fn ($pair) => $pair[0]['dateRange']);
        $this->assertCount(3, $ranges);
        foreach ($ranges as $range) {
            $this->assertLessThanOrEqual(100, CarbonImmutable::parse($range['from'])->diffInDays(CarbonImmutable::parse($range['to'])));
        }
        $this->assertSame('2026-01-01T00:00:00+01:00', $ranges->first()['from']);
        $this->assertStringStartsWith('2026-06-30T23:59:59', $ranges->last()['to']);
    }

    public function test_truncated_result_continues_from_last_record_date(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $this->credential($company);

        Http::fake([
            self::API.'/invoices/query/metadata*' => Http::sequence()
                ->push(['hasMore' => true, 'isTruncated' => true, 'invoices' => [$this->metadata('A', '2026-10-05'), $this->metadata('B', '2026-10-12')]])
                ->push(['hasMore' => false, 'isTruncated' => false, 'invoices' => [$this->metadata('B', '2026-10-12'), $this->metadata('C', '2026-10-20')]]),
        ]);

        $run = app(KsefInvoiceSyncService::class)->syncPeriod($company, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'));

        $this->assertSame([3, 3], [$run->found_count, $run->created_count]);
        $second = Http::recorded()[1][0];
        $this->assertStringStartsWith('2026-10-12T00:00:00', $second['dateRange']['from']);
        $this->assertStringContainsString('pageOffset=0', $second->url());
    }

    public function test_expired_token_triggers_one_relogin(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $this->credential($company);

        $this->fakeAuthentication(statusSequence: [200], extra: [
            self::API.'/invoices/query/metadata*' => Http::sequence()
                ->push(['status' => 401, 'title' => 'Unauthorized'], 401)
                ->push(['hasMore' => false, 'isTruncated' => false, 'invoices' => [$this->metadata('A')]]),
            self::API.'/auth/token/refresh' => Http::response(['status' => 401], 401),
        ]);

        $run = app(KsefInvoiceSyncService::class)->syncPeriod($company, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'));

        $this->assertSame(KsefSyncRun::STATUS_SUCCESS, $run->status, (string) $run->error);
        $this->assertSame(1, $run->created_count);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/auth/xades-signature'));
    }

    public function test_rate_limit_fails_run_and_pauses_company(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $credential = $this->credential($company);
        Http::fake([self::API.'/invoices/query/metadata*' => Http::response(
            ['status' => ['code' => 429, 'description' => 'Too Many Requests', 'details' => ['Przekroczono limit 20 żądań na godzinę.']]],
            429,
            ['Retry-After' => '120'],
        )]);

        $run = app(KsefInvoiceSyncService::class)->syncPeriod($company, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'));

        $this->assertSame(KsefSyncRun::STATUS_FAILED, $run->status);
        $this->assertStringContainsString('limit', $run->error);
        $this->assertTrue($credential->fresh()->isThrottled());

        $next = app(KsefInvoiceSyncService::class)->syncPeriod($company->fresh(), CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-31'));
        $this->assertSame(KsefSyncRun::STATUS_FAILED, $next->status);
        Http::assertSentCount(1);
    }

    public function test_local_budget_stops_before_ksef_limit(): void
    {
        config(['ksef.rate_budget.metadata' => ['per_minute' => 2, 'per_hour' => 2]]);
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $credential = $this->credential($company);
        Http::fake([self::API.'/invoices/query/metadata*' => Http::response(['hasMore' => false, 'isTruncated' => false, 'invoices' => []])]);

        $sync = app(KsefInvoiceSyncService::class);
        $sync->syncPeriod($company, CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-02'));
        $sync->syncPeriod($company->fresh(), CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-02'));
        $third = $sync->syncPeriod($company->fresh(), CarbonImmutable::parse('2026-10-01'), CarbonImmutable::parse('2026-10-02'));

        $this->assertSame(KsefSyncRun::STATUS_FAILED, $third->status);
        $this->assertStringContainsString('Wstrzymano', $third->error);
        $this->assertFalse($credential->fresh()->isThrottled(), 'Lokalny bufor nie udaje blokady po stronie KSeF.');
        Http::assertSentCount(2);
    }

    public function test_xml_fetcher_verifies_hash_from_metadata(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $credential = $this->credential($company);
        $good = '<Faktura>dobra</Faktura>';

        $ok = $this->storedInvoice($company, 'A', base64_encode(hash('sha256', $good, true)));
        $tampered = $this->storedInvoice($company, 'B', base64_encode(hash('sha256', 'inna treść', true)));

        Http::fake([
            self::API.'/invoices/ksef/'.$this->ksefNumber('A') => Http::response($good, 200, ['Content-Type' => 'application/xml']),
            self::API.'/invoices/ksef/'.$this->ksefNumber('B') => Http::response('<Faktura>podmieniona</Faktura>', 200, ['Content-Type' => 'application/xml']),
        ]);

        $result = app(KsefInvoiceXmlFetcher::class)->fetchPending($credential);

        $this->assertSame(['fetched' => 1, 'failed' => 1, 'stopped' => null], $result);
        $this->assertSame(KsefInvoice::XML_FETCHED, $ok->fresh()->xml_status);
        $this->assertSame($good, $ok->fresh()->xml->content);
        $this->assertSame(KsefInvoice::XML_PENDING, $tampered->fresh()->xml_status);
        $this->assertStringContainsString('Skrót', $tampered->fresh()->xml_error);
    }

    public function test_admin_uploads_pem_certificate_and_connection_is_verified(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $pem = $this->makeCertificatePem(self::NIP, 'rsa', 'haslo-klucza');
        $this->fakeAuthentication(statusSequence: [200]);

        $this->actingAs($this->admin())
            ->put(route('companies.ksef.update', $company), [
                'environment' => 'test',
                'subject_identifier_type' => 'certificateSubject',
                'certificate_format' => 'pem',
                'certificate_file' => UploadedFile::fake()->createWithContent('cert.crt', $pem['certificate']),
                'private_key_file' => UploadedFile::fake()->createWithContent('cert.key', $pem['key']),
                'private_key_password' => 'haslo-klucza',
            ])
            ->assertRedirect(route('companies.show', [
                'company' => $company,
                'tab' => 'ksef',
            ]))
            ->assertSessionHas('success');

        $credential = $company->fresh()->ksefCredential;
        $this->assertSame(KsefCredential::STATUS_CONNECTED, $credential->status);
        $this->assertSame('NIP '.self::NIP, $credential->certificate_identifier);

        $raw = DB::table('ksef_credentials')->first();
        $this->assertStringNotContainsString('PRIVATE KEY', $raw->private_key);
        $this->assertStringNotContainsString('PRIVATE KEY', (string) DB::table('audit_logs')->pluck('new_values')->implode(''));
        $this->assertStringNotContainsString('haslo-klucza', json_encode($credential->toArray()));
    }

    public function test_mismatched_key_upload_is_rejected_without_saving(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $first = $this->makeCertificatePem();
        $second = $this->makeCertificatePem();

        $this->actingAs($this->admin())
            ->put(route('companies.ksef.update', $company), [
                'environment' => 'test',
                'subject_identifier_type' => 'certificateSubject',
                'certificate_format' => 'pem',
                'certificate_file' => UploadedFile::fake()->createWithContent('cert.crt', $first['certificate']),
                'private_key_file' => UploadedFile::fake()->createWithContent('cert.key', $second['key']),
            ])
            ->assertSessionHasErrors('certificate');

        $this->assertSame(0, KsefCredential::count());
    }

    public function test_sync_endpoint_downloads_period_and_first_xml_batch(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $this->credential($company);
        $xml = '<Faktura>A</Faktura>';
        $metadata = $this->metadata('A', '2026-10-05', base64_encode(hash('sha256', $xml, true)));

        Http::fake([
            self::API.'/invoices/query/metadata*' => Http::response(['hasMore' => false, 'isTruncated' => false, 'invoices' => [$metadata]]),
            self::API.'/invoices/ksef/*' => Http::response($xml, 200, ['Content-Type' => 'application/xml']),
        ]);

        $this->actingAs($this->admin())
            ->post(route('companies.ksef.sync', $company), ['date_from' => '2026-10-01', 'date_to' => '2026-10-31', 'date_type' => 'Issue'])
            ->assertRedirect(route('companies.show', [
                'company' => $company,
                'tab' => 'ksef',
            ]))
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'nowych 1'));

        $invoice = KsefInvoice::sole();
        $this->assertSame(KsefInvoice::XML_FETCHED, $invoice->xml_status);

        $this->actingAs($this->admin())
            ->get(route('companies.show', ['company' => $company, 'tab' => 'ksef']))
            ->assertOk()
            ->assertSee('Historia pobrań');
        $this->actingAs($this->admin())->get(route('ksef-invoices.index'))->assertOk()->assertSee('FV/A/2026');
        $this->actingAs($this->admin())->get(route('ksef-invoices.show', $invoice))->assertOk()->assertSee('Warsztat A Sp. z o.o.');
        $this->actingAs($this->admin())->get(route('ksef-invoices.xml', $invoice))->assertOk()->assertSee('<Faktura>A</Faktura>', false);
    }

    public function test_viewer_sees_invoices_but_cannot_manage_certificate_or_sync(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $this->credential($company);

        $role = Role::create(['name' => 'ksef-podglad', 'guard_name' => 'web']);
        $role->givePermissionTo(Permission::firstOrCreate(['name' => 'ksef-invoices.view', 'guard_name' => 'web']));
        $viewer = User::factory()->create();
        $viewer->assignRole($role);

        $this->actingAs($viewer)->get(route('ksef-invoices.index'))->assertOk();
        $this->actingAs($viewer)->get(route('companies.ksef.show', $company))
            ->assertOk()
            ->assertDontSee('Zapisz i sprawdź połączenie')
            ->assertDontSee('Pobierz z KSeF');

        $this->actingAs($viewer)->post(route('companies.ksef.sync', $company), ['date_from' => '2026-10-01', 'date_to' => '2026-10-31', 'date_type' => 'Issue'])->assertForbidden();
        $this->actingAs($viewer)->post(route('companies.ksef.test', $company))->assertForbidden();
        $this->actingAs($viewer)->delete(route('companies.ksef.destroy', $company))->assertForbidden();
        $this->assertSame(1, KsefCredential::count());
    }

    public function test_setup_guide_is_shown_when_managing_certificate(): void
    {
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);

        $this->actingAs($this->admin())
            ->get(route('companies.show', ['company' => $company, 'tab' => 'ksef']))
            ->assertOk()
            ->assertSee('Podłącz KSeF')
            ->assertSee('Wnioskuj o certyfikat')
            ->assertDontSee('Pobierz faktury kosztowe')
            ->assertSee('ap-test.ksef.mf.gov.pl')
            ->assertSee('Testowe (TE)');
    }

    public function test_production_app_rejects_non_prod_ksef_environment(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $pem = $this->makeCertificatePem(self::NIP);

        $this->app['env'] = 'production';

        $this->assertSame(['prod' => 'Produkcyjne'], KsefCredential::selectableEnvironmentOptions());
        $this->assertSame('prod', KsefCredential::defaultEnvironment());

        $this->actingAs($admin)
            ->put(route('companies.ksef.update', $company), [
                'environment' => 'test',
                'subject_identifier_type' => 'certificateSubject',
                'certificate_format' => 'pem',
                'certificate_file' => UploadedFile::fake()->createWithContent('cert.crt', $pem['certificate']),
                'private_key_file' => UploadedFile::fake()->createWithContent('cert.key', $pem['key']),
            ])
            ->assertSessionHasErrors('environment');

        $this->assertSame(0, KsefCredential::count());

        $this->actingAs($admin)
            ->get(route('companies.show', ['company' => $company, 'tab' => 'ksef']))
            ->assertOk()
            ->assertSee('Tylko produkcja KSeF')
            ->assertSee('ap.ksef.mf.gov.pl')
            ->assertDontSee('Testowe (TE)');
    }

    public function test_production_app_blocks_sync_when_credential_is_still_on_test(): void
    {
        $admin = $this->admin();
        $company = Company::create(['name' => 'Alfa', 'nip' => self::NIP]);
        $this->credential($company);

        $this->app['env'] = 'production';

        $this->actingAs($admin)
            ->post(route('companies.ksef.sync', $company), [
                'date_from' => '2026-10-01',
                'date_to' => '2026-10-31',
                'date_type' => 'Issue',
            ])
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'produkcyjne API KSeF'));

        $this->actingAs($admin)
            ->post(route('companies.ksef.test', $company))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $message) => str_contains($message, 'produkcyjne API KSeF'));

        $this->expectException(\App\Exceptions\KsefException::class);
        \App\Services\Ksef\KsefClient::for('test');
    }

    private function admin(): User
    {
        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder', '--force' => true]);
        $user = User::factory()->create();
        $user->assignRole(Role::where('name', 'administrator')->first());

        return $user;
    }

    private function credential(Company $company, bool $withTokens = true): KsefCredential
    {
        $credential = KsefCredential::create(
            KsefCredential::certificateAttributes($this->makeCertificate(self::NIP)) + [
                'company_id' => $company->id,
                'environment' => 'test',
                'status' => KsefCredential::STATUS_CONNECTED,
            ],
        );

        if ($withTokens) {
            $credential->forceFill([
                'access_token' => 'stored-access',
                'access_token_expires_at' => now()->addMinutes(10),
                'refresh_token' => 'stored-refresh',
                'refresh_token_expires_at' => now()->addDays(5),
            ])->save();
        }

        return $credential;
    }

    /**
     * @param  array<int, int>  $statusSequence
     * @param  array<string, mixed>  $extra
     */
    private function fakeAuthentication(array $statusSequence, array $extra = []): void
    {
        $statuses = Http::sequence();
        foreach ($statusSequence as $code) {
            $statuses->push(['status' => ['code' => $code, 'description' => $code === 200 ? 'Sukces' : 'Brak przypisanych uprawnień']]);
        }

        Http::fake($extra + [
            self::API.'/auth/challenge' => Http::response([
                'challenge' => '20250604-CR-461EA5B000-537A6BA15D-D7',
                'timestamp' => now()->toIso8601String(),
                'timestampMs' => now()->getTimestampMs(),
                'clientIp' => '127.0.0.1',
            ]),
            self::API.'/auth/xades-signature*' => Http::response([
                'referenceNumber' => '20250604-AU-461EA5B000-537A6BA15D-D7',
                'authenticationToken' => ['token' => 'auth-op-jwt', 'validUntil' => now()->addMinutes(10)->toIso8601String()],
            ], 202),
            self::API.'/auth/rev2/*' => $statuses,
            self::API.'/auth/token/redeem' => Http::response([
                'accessToken' => ['token' => 'access-jwt', 'validUntil' => now()->addMinutes(15)->toIso8601String()],
                'refreshToken' => ['token' => 'refresh-jwt', 'validUntil' => now()->addDays(7)->toIso8601String()],
            ]),
        ]);
    }

    private function ksefNumber(string $suffix): string
    {
        return '5555555555-20261005-'.str_pad(strtoupper(bin2hex($suffix)), 12, '0', STR_PAD_LEFT).'-AF';
    }

    /**
     * @return array<string, mixed>
     */
    private function metadata(string $suffix, string $issueDate = '2026-10-05', ?string $hash = null): array
    {
        return [
            'ksefNumber' => $this->ksefNumber($suffix),
            'invoiceNumber' => "FV/{$suffix}/2026",
            'issueDate' => $issueDate,
            'invoicingDate' => $issueDate.'T10:00:00+00:00',
            'acquisitionDate' => $issueDate.'T10:00:05+00:00',
            'permanentStorageDate' => $issueDate.'T10:00:06+00:00',
            'seller' => ['nip' => '5555555555', 'name' => "Warsztat {$suffix} Sp. z o.o."],
            'buyer' => ['identifier' => ['type' => 'Nip', 'value' => self::NIP], 'name' => 'Alfa'],
            'netAmount' => 1000.0,
            'grossAmount' => 1230.0,
            'vatAmount' => 230.0,
            'currency' => 'PLN',
            'invoicingMode' => 'Online',
            'invoiceType' => 'Vat',
            'formCode' => ['systemCode' => 'FA (3)', 'schemaVersion' => '1-0E', 'value' => 'FA'],
            'isSelfInvoicing' => false,
            'hasAttachment' => false,
            'invoiceHash' => $hash ?? base64_encode(hash('sha256', $suffix, true)),
        ];
    }

    private function storedInvoice(Company $company, string $suffix, string $hash): KsefInvoice
    {
        return KsefInvoice::create(KsefInvoice::attributesFromMetadata($this->metadata($suffix, hash: $hash)) + [
            'company_id' => $company->id,
            'environment' => 'test',
            'subject_role' => KsefInvoice::ROLE_BUYER,
        ]);
    }
}
