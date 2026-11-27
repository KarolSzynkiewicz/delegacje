<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Integracja KSeF per spółka: certyfikat i tokeny, historia pobrań, faktury.
 *
 * Faktury to rekordy źródłowe — po imporcie ich nie edytujemy. Dopasowania
 * do banku i kosztów będą osobną warstwą powiązań, nie kolumnami tutaj.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ksef_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('environment', 10)->default('test');
            $table->string('subject_identifier_type', 30)->default('certificateSubject');

            // Szyfrowane przez cast 'encrypted' — w bazie leży ciphertext.
            $table->text('certificate');
            $table->text('private_key');

            $table->string('certificate_fingerprint', 64);
            $table->string('certificate_common_name')->nullable();
            $table->string('certificate_identifier', 40)->nullable();
            $table->string('certificate_issuer', 512)->nullable();
            $table->timestamp('certificate_valid_from')->nullable();
            $table->timestamp('certificate_valid_to')->nullable();

            $table->text('access_token')->nullable();
            $table->timestamp('access_token_expires_at')->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('refresh_token_expires_at')->nullable();

            $table->string('status', 20)->default('unverified');
            $table->timestamp('last_verified_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('throttled_until')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ksef_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('environment', 10);
            $table->string('subject_role', 10);
            $table->string('date_type', 20);
            $table->date('date_from');
            $table->date('date_to');
            $table->string('status', 20)->default('running');
            $table->unsignedInteger('found_count')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('existing_count')->default(0);
            $table->text('error')->nullable();
            $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'created_at']);
        });

        Schema::create('ksef_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('environment', 10);
            $table->string('subject_role', 10);
            $table->string('ksef_number', 36);

            $table->string('invoice_number', 256);
            $table->string('invoice_type', 20);
            $table->string('form_code', 30)->nullable();
            $table->date('issue_date');
            $table->timestamp('invoicing_date')->nullable();
            $table->timestamp('acquisition_date')->nullable();
            $table->timestamp('permanent_storage_date')->nullable();

            $table->string('seller_nip', 10);
            $table->string('seller_name', 512)->nullable();
            $table->string('buyer_identifier_type', 10)->nullable();
            $table->string('buyer_identifier', 50)->nullable();
            $table->string('buyer_name', 512)->nullable();

            // Netto i brutto w walucie faktury, VAT według KSeF zawsze w PLN.
            $table->decimal('net_amount', 15, 2);
            $table->decimal('gross_amount', 15, 2);
            $table->decimal('vat_amount_pln', 15, 2);
            $table->string('currency', 3);

            $table->string('invoicing_mode', 10)->nullable();
            $table->boolean('is_self_invoicing')->default(false);
            $table->boolean('has_attachment')->default(false);
            $table->string('invoice_hash', 44);
            $table->string('corrected_invoice_hash', 44)->nullable();
            $table->json('metadata');

            $table->string('xml_status', 10)->default('pending');
            $table->unsignedTinyInteger('xml_attempts')->default(0);
            $table->text('xml_error')->nullable();
            $table->timestamp('xml_fetched_at')->nullable();

            $table->foreignId('ksef_sync_run_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'environment', 'subject_role', 'ksef_number'], 'ksef_invoices_identity_unique');
            $table->index(['company_id', 'issue_date']);
            $table->index('seller_nip');
            $table->index(['xml_status', 'company_id']);
        });

        Schema::create('ksef_invoice_xmls', function (Blueprint $table) {
            $table->foreignId('ksef_invoice_id')->primary()->constrained()->cascadeOnDelete();
            $table->longText('content');
            $table->string('sha256', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ksef_invoice_xmls');
        Schema::dropIfExists('ksef_invoices');
        Schema::dropIfExists('ksef_sync_runs');
        Schema::dropIfExists('ksef_credentials');
    }
};
