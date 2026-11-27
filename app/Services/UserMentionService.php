<?php

namespace App\Services;

use App\Enums\WorkItemStatus;
use App\Events\CommentPosted;
use App\Models\ApprovalRequest;
use App\Models\Attachment;
use App\Models\Comment;
use App\Models\CommentMention;
use App\Models\ProjectTask;
use App\Models\TaskSubtask;
use App\Models\User;

class UserMentionService
{
    /** Wzorce @Nazwa — opcjonalny `!` (wzmianka) albo `?` (wniosek o zatwierdzenie). */
    public const MENTION_REGEX = '/@([\w\-\.@]+)([!?])?/u';

    /**
     * Dopasowanie użytkownika po fragmencie po @ — bez rozróżniania wielkości liter.
     * Kolejność: dokładna nazwa → unikalne pierwsze imię → unikalny prefiks nazwy.
     * Dzięki temu `@daria` łapie `Daria` / `Daria Kowalska` (gdy jednoznaczne).
     */
    public static function resolveUserByMentionHandle(string $handle): ?User
    {
        $matched = self::matchKnownUserName(
            $handle,
            User::orderedDirectory()
                ->map(fn (User $user): array => ['name' => $user->name])
                ->all()
        );

        if ($matched === null) {
            return null;
        }

        return User::orderedDirectory()
            ->first(fn (User $user): bool => $user->name === $matched);
    }

    /**
     * @param  array<int, array{name?: string}>  $knownUsers
     */
    public static function matchKnownUserName(string $handle, array $knownUsers): ?string
    {
        $needle = mb_strtolower(trim($handle), 'UTF-8');
        if ($needle === '' || $needle === 'wszyscy') {
            return null;
        }

        $names = [];
        foreach ($knownUsers as $user) {
            if (! isset($user['name'])) {
                continue;
            }
            $name = trim((string) $user['name']);
            if ($name !== '') {
                $names[] = $name;
            }
        }
        $names = array_values(array_unique($names));

        foreach ($names as $name) {
            if (mb_strtolower($name, 'UTF-8') === $needle) {
                return $name;
            }
        }

        $byFirstName = [];
        foreach ($names as $name) {
            $first = preg_split('/\s+/u', $name, 2)[0] ?? '';
            if ($first !== '' && mb_strtolower($first, 'UTF-8') === $needle) {
                $byFirstName[] = $name;
            }
        }
        if (count($byFirstName) === 1) {
            return $byFirstName[0];
        }

        $byPrefix = [];
        foreach ($names as $name) {
            if (str_starts_with(mb_strtolower($name, 'UTF-8'), $needle)) {
                $byPrefix[] = $name;
            }
        }
        if (count($byPrefix) === 1) {
            return $byPrefix[0];
        }

        return null;
    }

    /**
     * @return list<string> unikalne dopasowane ciągi po @
     */
    public static function extractHandles(string $text): array
    {
        preg_match_all(self::MENTION_REGEX, $text, $matches);

        return array_values(array_unique($matches[1] ?? []));
    }

    /**
     * @return list<string> unikalne handele z `@nazwa!` (wzmianka w backlogu, nie sama notyfikacja)
     */
    public static function extractTaskHandles(string $text): array
    {
        preg_match_all(self::MENTION_REGEX, $text, $matches, PREG_SET_ORDER);

        $handles = [];
        foreach ($matches as $match) {
            if (($match[2] ?? '') === '!') {
                $handles[] = $match[1];
            }
        }

        return array_values(array_unique($handles));
    }

    /**
     * @return list<string> unikalne handele z `@nazwa?` (wniosek o zatwierdzenie)
     */
    public static function extractApprovalHandles(string $text): array
    {
        preg_match_all(self::MENTION_REGEX, $text, $matches, PREG_SET_ORDER);

        $handles = [];
        foreach ($matches as $match) {
            if (($match[2] ?? '') === '?') {
                $handles[] = $match[1];
            }
        }

        return array_values(array_unique($handles));
    }

    /**
     * Usuwa @wzmianki z tekstu (osoba jest już w assigned_to).
     */
    public static function stripMentionTokens(string $text): string
    {
        $stripped = preg_replace(self::MENTION_REGEX, ' ', $text) ?? $text;
        $stripped = preg_replace('/\s+/u', ' ', $stripped) ?? $stripped;

        return trim($stripped);
    }

    /**
     * Chip wzmianki: ikona rodzaju + nazwa (edytor i treść komentarza).
     */
    public static function mentionChipHtml(string $name, string $suffix = '', bool $isSelf = false, bool $isEveryone = false): string
    {
        $kind = match ($suffix) {
            '!' => 'task',
            '?' => 'approval',
            default => 'notify',
        };
        $icon = match ($kind) {
            'task' => 'bi-check2-square',
            'approval' => 'bi-question-lg',
            default => 'bi-at',
        };
        $title = match ($kind) {
            'task' => 'Zadanie',
            'approval' => 'Prośba o zatwierdzenie',
            default => $isSelf ? 'Wzmianka o Tobie' : 'Wzmianka',
        };
        $classes = 'comment-chip comment-chip--'.$kind;
        if ($isSelf) {
            $classes .= ' comment-chip--you';
        }
        if ($isEveryone) {
            $classes .= ' comment-chip--all';
        }
        $label = $isEveryone ? 'wszyscy' : $name;

        return '<span class="'.$classes.'" title="'.e($title).'">'
            .'<i class="bi '.$icon.'" aria-hidden="true"></i>'
            .'<span class="comment-chip__name">'.e($label).'</span>'
            .'</span>';
    }

    /**
     * Podświetla tylko te @wzmianki, które odpowiadają realnym użytkownikom.
     * Tekst musi być już przez e() (HTML-escaped) przed wywołaniem.
     *
     * @param  array<int, array{name: string, initials: string}>  $knownUsers
     */
    public static function highlightMentions(string $escapedText, array $knownUsers): string
    {
        $selfName = auth()->user()?->name;

        return preg_replace_callback(
            self::MENTION_REGEX,
            static function (array $m) use ($knownUsers, $selfName): string {
                $handle = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $suffix = ($m[2] ?? '') === '!' || ($m[2] ?? '') === '?' ? $m[2] : '';

                if (mb_strtolower($handle, 'UTF-8') === 'wszyscy') {
                    return self::mentionChipHtml('wszyscy', $suffix, false, true);
                }

                $canonical = self::matchKnownUserName($handle, $knownUsers);
                if ($canonical !== null) {
                    $isSelf = is_string($selfName)
                        && mb_strtolower($canonical, 'UTF-8') === mb_strtolower($selfName, 'UTF-8');

                    return self::mentionChipHtml($canonical, $suffix, $isSelf);
                }

                return '@'.e($handle).$suffix;
            },
            $escapedText
        ) ?? $escapedText;
    }

    /** Odwołania #1, #2 … do podzadań zadania (tekst już po e(); może zawierać np. &lt;br /&gt;). */
    public const SUBTASK_REF_REGEX = '/(?<!\w)#(\d+)\b/u';

    /**
     * Zamienia #n na kartę z odznaką #n i nazwą podzadania (jak na liście / widoku podzadań).
     */
    public static function highlightSubtaskRefs(string $escapedText, ProjectTask $task): string
    {
        $task->loadMissing('subtasks');
        $nameByDisplayNum = [];
        foreach ($task->subtasks->sortBy(['created_at', 'id'])->values() as $i => $subtask) {
            $nameByDisplayNum[$i + 1] = (string) ($subtask->name ?? '');
        }
        if ($nameByDisplayNum === []) {
            return $escapedText;
        }

        return preg_replace_callback(
            self::SUBTASK_REF_REGEX,
            static function (array $m) use ($nameByDisplayNum): string {
                $n = (int) $m[1];
                if (! isset($nameByDisplayNum[$n])) {
                    return $m[0];
                }

                $rawName = $nameByDisplayNum[$n];
                $title = e($rawName !== '' ? $rawName : '—');

                return '<div class="card subtask-ref-card mb-2">'
                    .'<div class="subtask-ref-card-inner d-flex align-items-start gap-2">'
                    .'<span class="badge badge-secondary subtask-num fw-semibold flex-shrink-0" title="Podzadanie #'.$n.' w tym zadaniu">#'
                    .$n
                    .'</span>'
                    .'<span class="small text-break flex-grow-1 subtask-ref-card-title" style="min-width:0">'.$title.'</span>'
                    .'</div></div><br />';
            },
            $escapedText
        ) ?? $escapedText;
    }

    /**
     * Tworzy wzmianki / wnioski i emituje CommentPosted (powiadomienia idą listenerem).
     *
     * @return list<int> ID użytkowników z @nazwa (bez @nazwa! / @nazwa?)
     */
    public function processComment(Comment $comment, User $author): array
    {
        $mentionUserIds = $this->mentionUserIds($comment, $author);
        $this->createCommentMentions($comment, $author);
        $this->createApprovalRequests($comment, $author);
        CommentPosted::dispatch($comment, $author, $mentionUserIds);

        return $mentionUserIds;
    }

    /**
     * Zwykłe `@nazwa` → CommentMentioned. `@nazwa!` dostaje tylko TaskAssigned (CommentMention).
     *
     * @return list<int>
     */
    private function mentionUserIds(Comment $comment, User $author): array
    {
        $notifiedIds = [];
        $notifyEveryone = false;
        $notifyHandles = [];

        preg_match_all(self::MENTION_REGEX, (string) ($comment->body ?? ''), $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $handle = $match[1];
            $suffix = $match[2] ?? '';
            if (mb_strtolower($handle, 'UTF-8') === 'wszyscy') {
                // `@wszyscy!` nie tworzy CommentMention — zostaje broadcast powiadomień.
                if ($suffix !== '?') {
                    $notifyEveryone = true;
                }

                continue;
            }
            // `!` = zadanie (TaskAssigned), `?` = wniosek — bez CommentMentioned
            if ($suffix === '!' || $suffix === '?') {
                continue;
            }
            $notifyHandles[] = $handle;
        }

        foreach (array_values(array_unique($notifyHandles)) as $name) {
            $user = self::resolveUserByMentionHandle($name);

            if (! $user || (int) $user->id === (int) $author->id) {
                continue;
            }

            $notifiedIds[] = $user->id;
        }

        if ($notifyEveryone) {
            User::where('id', '!=', $author->id)
                ->whereNotIn('id', $notifiedIds)
                ->pluck('id')
                ->each(function ($id) use (&$notifiedIds): void {
                    $notifiedIds[] = (int) $id;
                });
        }

        return array_values(array_unique($notifiedIds));
    }

    /**
     * `@nazwa!` tworzy wzmiankę w backlogu dla wskazanej osoby (także dla autora). Bez `@wszyscy!`.
     */
    public function createCommentMentions(Comment $comment, User $author): void
    {
        $handles = self::extractTaskHandles((string) ($comment->body ?? ''));
        if ($handles === []) {
            return;
        }

        $comment->loadMissing(['commentable', 'parent']);
        $assignedIds = [];

        foreach ($handles as $handle) {
            if (mb_strtolower($handle, 'UTF-8') === 'wszyscy') {
                continue;
            }

            $user = self::resolveUserByMentionHandle($handle);
            if (! $user) {
                continue;
            }

            if (isset($assignedIds[$user->id])) {
                continue;
            }
            $assignedIds[$user->id] = true;

            if ($comment->mentions()->where('assigned_to', $user->id)->exists()) {
                continue;
            }

            CommentMention::query()->create([
                'comment_id' => $comment->id,
                'assigned_to' => $user->id,
                'created_by' => $author->id,
                'title' => $this->mentionTitle($comment, $author),
                'status' => WorkItemStatus::Pending,
            ]);
        }
    }

    /**
     * `@nazwa?` tworzy wniosek o zatwierdzenie. Bez `@wszyscy?`.
     * Tekst przed `//` to tytuł, po `//` opis.
     */
    public function createApprovalRequests(Comment $comment, User $author): void
    {
        $handles = self::extractApprovalHandles((string) ($comment->body ?? ''));
        if ($handles === []) {
            return;
        }

        $comment->loadMissing(['attachments', 'commentable']);
        $assignedIds = [];

        foreach ($handles as $handle) {
            if (mb_strtolower($handle, 'UTF-8') === 'wszyscy') {
                continue;
            }

            $user = self::resolveUserByMentionHandle($handle);
            if (! $user) {
                continue;
            }

            if (isset($assignedIds[$user->id])) {
                continue;
            }
            $assignedIds[$user->id] = true;

            if (ApprovalRequest::query()
                ->where('comment_id', $comment->id)
                ->where('approver_id', $user->id)
                ->exists()) {
                continue;
            }

            $fields = $this->approvalFields($comment, $author);
            $approval = ApprovalRequest::query()->create([
                'name' => $fields['title'],
                'description' => $fields['description'],
                'approver_id' => $user->id,
                'created_by' => $author->id,
                'comment_id' => $comment->id,
            ]);

            Attachment::copyAllTo($comment, $approval, 'approvals');
        }
    }

    private function mentionTitle(Comment $comment, User $author): string
    {
        $request = self::stripMentionTokens((string) ($comment->body ?? ''));
        if ($request === '') {
            return 'Wzmianka od '.$author->name;
        }

        return mb_substr($request, 0, 255);
    }

    /**
     * Tytuł = treść przed `//` (bez @wzmianek). Opis = treść po `//`.
     * `https://` nie rozdziela (unika się `:` przed `//`).
     *
     * @return array{title: string, description: string|null}
     */
    public static function approvalFieldsFromBody(string $body, string $fallbackTitle): array
    {
        $parts = preg_split('/(?<!:)\/\//u', $body, 2) ?: [$body];
        $title = self::stripMentionTokens((string) ($parts[0] ?? ''));
        $description = isset($parts[1]) ? trim((string) $parts[1]) : '';

        if ($title === '') {
            $title = $fallbackTitle;
        }

        return [
            'title' => mb_substr($title, 0, 255),
            'description' => $description === '' ? null : $description,
        ];
    }

    /**
     * @return array{title: string, description: string|null}
     */
    private function approvalFields(Comment $comment, User $author): array
    {
        return self::approvalFieldsFromBody(
            (string) ($comment->body ?? ''),
            'Wniosek od '.$author->name
        );
    }

    /**
     * Wysyła powiadomienia o wzmiance w nazwie podzadania i tworzy zadania (zwykłe `@osoba`, bez `!`).
     */
    public function notifySubtaskMentions(ProjectTask $task, TaskSubtask $subtask, string $name, User $author): void
    {
        $this->createSubtaskMentionTasks($task, $subtask, $name, $author);
    }

    /**
     * `@osoba` w podzadaniu = przypisanie tego checkboxa, nie klon zadania.
     */
    public function createSubtaskMentionTasks(ProjectTask $task, TaskSubtask $subtask, string $name, User $author): void
    {
        $handles = self::extractHandles($name);
        if ($handles === []) {
            return;
        }

        $assignee = null;
        foreach ($handles as $handle) {
            if (mb_strtolower($handle, 'UTF-8') === 'wszyscy') {
                continue;
            }

            $user = self::resolveUserByMentionHandle($handle);
            if ($user) {
                $assignee = $user;
                break;
            }
        }

        if (! $assignee) {
            return;
        }

        $work = self::stripMentionTokens($name);
        $subtask->update([
            'name' => $work !== '' ? $work : $name,
            'assigned_to' => $assignee->id,
        ]);
    }
}
