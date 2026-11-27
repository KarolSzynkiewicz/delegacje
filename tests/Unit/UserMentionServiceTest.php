<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\UserMentionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserMentionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_extract_handles_keeps_bang_mentions_as_plain_handles(): void
    {
        $handles = UserMentionService::extractHandles('Cześć @robert! i @anna oraz @wszyscy!');

        $this->assertSame(['robert', 'anna', 'wszyscy'], $handles);
    }

    public function test_extract_task_handles_only_takes_bang_suffix(): void
    {
        $handles = UserMentionService::extractTaskHandles('Cześć @robert! i @anna oraz @wszyscy! i znowu @robert!');

        $this->assertSame(['robert', 'wszyscy'], $handles);
    }

    public function test_plain_mention_is_not_a_task_handle(): void
    {
        $this->assertSame([], UserMentionService::extractTaskHandles('@robert sprawdź to'));
    }

    public function test_highlight_includes_bang_for_known_users(): void
    {
        $html = UserMentionService::highlightMentions(
            e('@robert! i @anna'),
            [
                ['name' => 'robert', 'initials' => 'R'],
                ['name' => 'anna', 'initials' => 'A'],
            ]
        );

        $this->assertStringContainsString('comment-chip--task', $html);
        $this->assertStringContainsString('>robert</span>', $html);
        $this->assertStringContainsString('comment-chip--notify', $html);
        $this->assertStringContainsString('>anna</span>', $html);
    }

    public function test_highlight_everyone_bang_stays_warning(): void
    {
        $html = UserMentionService::highlightMentions(e('@wszyscy!'), []);

        $this->assertStringContainsString('comment-chip--all', $html);
        $this->assertStringContainsString('comment-chip--task', $html);
        $this->assertStringContainsString('>wszyscy</span>', $html);
    }

    public function test_highlight_marks_mention_of_logged_in_user(): void
    {
        $me = new \App\Models\User(['name' => 'karol']);
        $me->id = 1;
        $this->actingAs($me);

        $html = UserMentionService::highlightMentions(
            e('@karol sprawdź i @robert!'),
            [
                ['name' => 'karol', 'initials' => 'K'],
                ['name' => 'robert', 'initials' => 'R'],
            ]
        );

        $this->assertStringContainsString('comment-chip--you', $html);
        $this->assertStringContainsString('>karol</span>', $html);
        $this->assertStringContainsString('comment-chip--task', $html);
        $this->assertStringContainsString('>robert</span>', $html);
    }

    public function test_strip_mention_tokens_leaves_the_actual_work(): void
    {
        $this->assertSame(
            'zrób cośtam',
            UserMentionService::stripMentionTokens('@kiero@kiero.kiero zrób cośtam')
        );
        $this->assertSame(
            'weź klucze',
            UserMentionService::stripMentionTokens('@robert! weź klucze')
        );
        $this->assertSame('', UserMentionService::stripMentionTokens('@robert'));
        $this->assertSame(
            'podpisz',
            UserMentionService::stripMentionTokens('@robert? podpisz')
        );
    }

    public function test_extract_approval_handles_only_takes_question_suffix(): void
    {
        $handles = UserMentionService::extractApprovalHandles('Cześć @robert? i @anna oraz @wszyscy? i @robert!');

        $this->assertSame(['robert', 'wszyscy'], $handles);
    }

    public function test_highlight_includes_question_for_known_users(): void
    {
        $html = UserMentionService::highlightMentions(
            e('@robert? i @anna'),
            [
                ['name' => 'robert', 'initials' => 'R'],
                ['name' => 'anna', 'initials' => 'A'],
            ]
        );

        $this->assertStringContainsString('comment-chip--approval', $html);
        $this->assertStringContainsString('>robert</span>', $html);
        $this->assertStringContainsString('comment-chip--notify', $html);
        $this->assertStringContainsString('>anna</span>', $html);
    }

    public function test_approval_fields_split_title_and_description_on_double_slash(): void
    {
        $fields = UserMentionService::approvalFieldsFromBody(
            '@robert? czy zgadzasz się na kota?? //plis zgodzisz się? kocham kotki bardzo są takie słodkie',
            'Wniosek'
        );

        $this->assertSame('czy zgadzasz się na kota??', $fields['title']);
        $this->assertSame('plis zgodzisz się? kocham kotki bardzo są takie słodkie', $fields['description']);
    }

    public function test_approval_fields_do_not_split_on_https(): void
    {
        $fields = UserMentionService::approvalFieldsFromBody(
            '@robert? zobacz https://kotki.pl/foto',
            'Wniosek'
        );

        $this->assertSame('zobacz https://kotki.pl/foto', $fields['title']);
        $this->assertNull($fields['description']);
    }

    public function test_resolve_handle_is_case_insensitive(): void
    {
        $daria = User::factory()->create(['name' => 'Daria']);

        $this->assertTrue($daria->is(UserMentionService::resolveUserByMentionHandle('daria')));
        $this->assertTrue($daria->is(UserMentionService::resolveUserByMentionHandle('DARIA')));
        $this->assertTrue($daria->is(UserMentionService::resolveUserByMentionHandle('Daria')));
    }

    public function test_resolve_handle_matches_unique_first_name(): void
    {
        $daria = User::factory()->create(['name' => 'Daria Kowalska']);
        User::factory()->create(['name' => 'Anna Nowak']);

        $this->assertTrue($daria->is(UserMentionService::resolveUserByMentionHandle('daria')));
        $this->assertTrue($daria->is(UserMentionService::resolveUserByMentionHandle('Daria Kowalska')));
    }

    public function test_resolve_handle_stays_ambiguous_for_shared_first_name(): void
    {
        User::factory()->create(['name' => 'Daria Kowalska']);
        User::factory()->create(['name' => 'Daria Nowak']);

        $this->assertNull(UserMentionService::resolveUserByMentionHandle('daria'));
        $this->assertNotNull(UserMentionService::resolveUserByMentionHandle('Daria Kowalska'));
    }

    public function test_highlight_is_case_insensitive_for_known_users(): void
    {
        $html = UserMentionService::highlightMentions(
            e('@daria sprawdź to'),
            [['name' => 'Daria', 'initials' => 'D']]
        );

        $this->assertStringContainsString('comment-chip--notify', $html);
        $this->assertStringContainsString('>Daria</span>', $html);
    }
}
