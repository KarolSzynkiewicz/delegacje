<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Enums\WorkItemStatus;
use App\Enums\WorkItemType;
use App\Livewire\TasksGrid;
use App\Livewire\TaskSubtasks;
use App\Models\ProcedureTemplate;
use App\Models\Project;
use App\Models\ProjectTask;
use App\Models\Sprint;
use App\Models\TaskSubtask;
use App\Models\User;
use App\Models\WarehouseDispatch;
use App\Models\WorkItem;
use App\Notifications\TaskAssigned;
use App\Services\ProcedureRunService;
use App\Support\WorkItemListNavigator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class WorkItemBacklogTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('db:seed', ['--class' => 'UserRoleSeeder']);

        $this->user = User::factory()->create(['name' => 'karol']);
        $adminRole = \Spatie\Permission\Models\Role::where('name', 'administrator')->first();
        if ($adminRole) {
            $this->user->assignRole($adminRole);
        }
    }

    public function test_creating_a_task_indexes_a_work_item(): void
    {
        $this->actingAs($this->user);

        $task = ProjectTask::query()->create([
            'name' => 'DR do Berlina',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $item = WorkItem::query()->where('source_type', 'project_task')->where('source_id', $task->id)->first();

        $this->assertNotNull($item);
        $this->assertSame(WorkItemType::Task, $item->type);
        $this->assertSame('DR do Berlina', $item->title);
        $this->assertSame($this->user->id, $item->assignee_id);
        $this->assertSame($this->user->id, $item->created_by_id);
        $this->assertSame(WorkItemStatus::Pending, $item->status);
    }

    public function test_sync_does_not_recast_a_task_that_later_gets_a_slot(): void
    {
        $this->actingAs($this->user);

        $task = ProjectTask::query()->create([
            'name' => 'Zwykłe zadanie ze slotem',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $this->assertSame(WorkItemType::Task, WorkItem::query()->where('source_id', $task->id)->first()?->type);

        $task->update([
            'starts_at' => now()->addDay()->setTime(10, 0),
            'ends_at' => now()->addDay()->setTime(11, 0),
        ]);

        $this->assertSame(WorkItemType::Task, WorkItem::query()->where('source_id', $task->id)->first()?->type);
        $this->assertFalse($task->fresh()->isMeeting());
    }

    public function test_grid_shows_created_by_and_filters_to_items_i_initiated(): void
    {
        $other = User::factory()->create(['name' => 'Ola Kowalska']);

        ProjectTask::query()->create([
            'name' => 'Moja inicjatywa XYZ',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $other->id,
            'created_by' => $this->user->id,
        ]);

        ProjectTask::query()->create([
            'name' => 'Ich inicjatywa XYZ',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $other->id,
        ]);

        $component = Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSee('Moja inicjatywa XYZ')
            ->assertSee('Ich inicjatywa XYZ')
            ->assertSee('Ola Kowalska')
            ->assertSee('Utworzono przez');

        $this->assertContains('created_by', $component->get('visibleColumns'));

        $component->set('createdByFilter', 'me')
            ->assertSee('Utworzono przez: Ja')
            ->assertSee('Moja inicjatywa XYZ')
            ->assertDontSee('Ich inicjatywa XYZ');

        $component->call('toggleColumn', 'created_by');
        $this->assertNotContains('created_by', $component->get('visibleColumns'));

        $component->call('toggleColumn', 'created_by');
        $this->assertContains('created_by', $component->get('visibleColumns'));

        $component->call('clearFilter', 'createdByFilter')
            ->assertSet('createdByFilter', '')
            ->assertSee('Ich inicjatywa XYZ');
    }

    public function test_procedure_run_indexes_as_procedure_not_as_task(): void
    {
        $this->actingAs($this->user);

        $template = ProcedureTemplate::query()->create([
            'name' => 'Onboarding',
            'created_by' => $this->user->id,
            'definition' => $this->linearProcedureDefinition(),
        ]);

        $run = app(ProcedureRunService::class)->startRun($template, [
            'name_suffix' => 'Jan',
            'assigned_to' => $this->user->id,
        ]);

        $this->assertSame(1, WorkItem::query()->where('type', WorkItemType::ProcedureRun)->count());
        $this->assertSame(0, WorkItem::query()->where('source_type', 'project_task')->where('source_id', $run->task->id)->count());

        $item = WorkItem::query()->where('type', WorkItemType::ProcedureRun)->first();
        $this->assertSame('Onboarding · Jan', $item->title);
        $this->assertSame($this->user->id, $item->assignee_id);
        $this->assertSame($this->user->id, $item->created_by_id);
        $this->assertSame($run->id, $item->source_id);
        $this->assertFalse($item->expandable());
        $this->assertSame('W trakcie', $item->statusLabel());
    }

    public function test_procedure_and_mention_are_one_liners_with_task_status_pills(): void
    {
        $this->actingAs($this->user);

        $template = ProcedureTemplate::query()->create([
            'name' => 'Onboarding',
            'created_by' => $this->user->id,
            'definition' => $this->linearProcedureDefinition(),
        ]);
        app(ProcedureRunService::class)->startRun($template, [
            'name_suffix' => 'Jan',
            'assigned_to' => $this->user->id,
        ]);
        $procedureItem = WorkItem::query()->where('type', WorkItemType::ProcedureRun)->first();

        $robert = User::factory()->create(['name' => 'robert']);
        $project = Project::factory()->create();
        $this->post(route('comments.store'), [
            'commentable_type' => 'project',
            'commentable_id' => $project->id,
            'body' => '@robert! sprawdź to',
        ]);
        $mentionItem = WorkItem::query()->where('type', WorkItemType::FollowUp)->first();

        $this->assertNotNull($procedureItem);
        $this->assertNotNull($mentionItem);
        $this->assertFalse($procedureItem->expandable());
        $this->assertFalse($mentionItem->expandable());
        $this->assertSame('comment_mention', $mentionItem->source_type);
        $this->assertStringContainsString('#comment-', $mentionItem->openUrl());
        $this->assertStringContainsString(route('projects.show', $project), $mentionItem->openUrl());
        $this->assertSame(route('projects.show', $project), $mentionItem->sourceCard()['url']);
        $this->assertSame($project->name, $mentionItem->sourceCard()['label']);
        $this->assertSame(\App\WorkItems\StatusWidget::BinarySelect, $mentionItem->statusWidget());

        $html = Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSee('Onboarding · Jan')
            ->assertSee('sprawdź to')
            ->assertSee('Wzmianka')
            ->assertSee('Oczekujące')
            ->assertDontSee('Zakończona')
            ->html();

        $this->assertStringNotContainsString("toggleExpand({$procedureItem->id})", $html);
        $this->assertStringNotContainsString("toggleExpand({$mentionItem->id})", $html);
        $this->assertStringContainsString('tg-status-badge', $html);
        $this->assertStringNotContainsString("quickStatusChange({$procedureItem->id}", $html);
        $this->assertStringContainsString("quickStatusChange({$mentionItem->id}, 'pending')", $html);
        $this->assertStringContainsString("quickStatusChange({$mentionItem->id}, 'completed')", $html);
        $this->assertStringNotContainsString("quickStatusChange({$mentionItem->id}, 'in_progress')", $html);
        $this->assertStringNotContainsString("quickStatusChange({$mentionItem->id}, 'cancelled')", $html);
        $this->assertStringContainsString(WorkItemListNavigator::itemUrl($mentionItem), $html);
        $this->assertStringContainsString('bi-folder', $html);
    }

    public function test_grid_completes_a_mention_without_creating_a_task(): void
    {
        $this->actingAs($this->user);

        $robert = User::factory()->create(['name' => 'robert']);
        $project = Project::factory()->create();
        $this->post(route('comments.store'), [
            'commentable_type' => 'project',
            'commentable_id' => $project->id,
            'body' => '@robert! sprawdź to',
        ]);

        $item = WorkItem::query()->where('type', WorkItemType::FollowUp)->first();
        $this->assertNotNull($item);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->call('quickStatusChange', $item->id, 'completed');

        $this->assertSame(WorkItemStatus::Completed, $item->fresh()->status);
        $this->assertSame(0, ProjectTask::query()->where('subject_type', 'comment')->count());
        $this->assertTrue($item->source->fresh()->isCompleted());
    }

    public function test_callback_task_is_typed_separately_and_hidden_by_default(): void
    {
        $this->actingAs($this->user);

        ProjectTask::createIntended(WorkItemType::Callback, [
            'name' => 'Oddzwonić do Jan Kowalski #12',
            'category' => 'Rekrutacja',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $item = WorkItem::query()->first();
        $this->assertSame(WorkItemType::Callback, $item->type);
        $this->assertFalse($item->expandable());
        $this->assertSame(\App\WorkItems\StatusWidget::BinarySelect, $item->statusWidget());

        $html = Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertDontSee('Oddzwonić do Jan Kowalski #12')
            ->call('toggleType', WorkItemType::Callback->value)
            ->assertSee('Oddzwonić do Jan Kowalski #12')
            ->assertSee('Oddzwonienie')
            ->assertSee('Oczekujące')
            ->html();

        $this->assertStringContainsString('tg-status-badge', $html);
        $this->assertStringContainsString("quickStatusChange({$item->id}, 'pending')", $html);
        $this->assertStringContainsString("quickStatusChange({$item->id}, 'completed')", $html);
        $this->assertStringNotContainsString("quickStatusChange({$item->id}, 'in_progress')", $html);
        $this->assertStringNotContainsString("quickStatusChange({$item->id}, 'cancelled')", $html);
        $this->assertStringNotContainsString("toggleExpand({$item->id})", $html);
    }

    public function test_meeting_task_is_typed_separately_and_visible_by_default(): void
    {
        $this->actingAs($this->user);

        $starts = now()->addDay()->setTime(10, 0);
        ProjectTask::createIntended(WorkItemType::Meeting, [
            'name' => 'Spotkanie rekrutacyjne: Jan Kowalski #12',
            'category' => 'Rekrutacja',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addHour(),
            'participant_ids' => [$this->user->id],
        ]);

        $item = WorkItem::query()->first();
        $this->assertSame(WorkItemType::Meeting, $item->type);
        $this->assertFalse($item->expandable());
        $this->assertTrue($item->supports('category'));
        $this->assertTrue($item->writable('category'));
        $this->assertSame(\App\WorkItems\StatusWidget::BinarySelect, $item->statusWidget());

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSee('Spotkanie rekrutacyjne: Jan Kowalski #12')
            ->assertSee('Spotkanie')
            ->assertSee('Oczekujące')
            ->assertSeeHtml("startEdit({$item->id}, 'category'");
    }

    public function test_callback_show_page_is_not_a_task_workspace(): void
    {
        $this->actingAs($this->user);

        $candidate = \App\Models\RecruitmentCandidate::query()->create([
            'first_name' => 'Jan',
            'last_name' => 'Kowalski',
            'email' => 'jan.kowalski@example.test',
        ]);
        $lead = \App\Models\RecruitmentLead::query()->create([
            'candidate_id' => $candidate->id,
        ]);
        $process = \App\Models\RecruitmentProcess::query()->create([
            'lead_id' => $lead->id,
            'candidate_id' => $candidate->id,
            'status' => \App\Enums\RecruitmentStatus::WTrakcieKontaktu,
            'assigned_recruiter_id' => $this->user->id,
        ]);

        $task = ProjectTask::createIntended(WorkItemType::Callback, [
            'name' => 'Oddzwonić do Jan Kowalski #'.$process->id,
            'description' => 'Po 17:00',
            'category' => 'Rekrutacja',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
            'recruitment_process_id' => $process->id,
            'due_date' => now()->addDay()->toDateString(),
        ]);

        $this->get(route('tasks.show', $task))
            ->assertOk()
            ->assertSee('Oddzwonienie')
            ->assertSee('zlecił Ci oddzwonienie')
            ->assertSee('Jan Kowalski')
            ->assertSee('prosi o kontakt')
            ->assertSee('Po 17:00')
            ->assertSee('Oznacz jako zrobione')
            ->assertSee('Notatka na karcie kandydata')
            ->assertDontSeeLivewire(TaskSubtasks::class)
            ->assertDontSee('Dziennik operacyjny')
            ->assertDontSee('Wpisz nazwę podzadania')
            ->assertDontSee('Rozpocznij');

        $this->from(route('tasks.show', $task))
            ->post(route('comments.store'), [
                'commentable_type' => 'recruitment_candidate',
                'commentable_id' => $candidate->id,
                'body' => 'Oddzwoniłem, oddzwoni jutro.',
            ])
            ->assertRedirect();

        $this->assertSame(0, $task->comments()->count());
        $this->assertSame(0, $process->comments()->count());
        $this->assertSame(1, $candidate->comments()->count());
        $this->assertSame('Oddzwoniłem, oddzwoni jutro.', $candidate->comments()->first()->body);

        $this->from(route('tasks.show', $task))
            ->post(route('tasks.toggle-done', $task))
            ->assertRedirect();

        $this->assertSame(TaskStatus::COMPLETED, $task->fresh()->status);
    }

    public function test_subtask_mention_assigns_instead_of_cloning_a_task(): void
    {
        Notification::fake();

        $robert = User::factory()->create(['name' => 'robert']);
        $parent = ProjectTask::query()->create([
            'name' => 'Przygotowanie wyjazdu',
            'status' => TaskStatus::PENDING,
            'created_by' => $this->user->id,
        ]);

        Livewire::actingAs($this->user)
            ->test(TaskSubtasks::class, ['task' => $parent])
            ->set('newSubtaskName', '@robert weź klucze')
            ->call('addSubtask');

        $subtask = TaskSubtask::query()->where('task_id', $parent->id)->first();
        $this->assertSame($robert->id, $subtask->assigned_to);
        $this->assertSame('weź klucze', $subtask->name);
        $this->assertSame(0, ProjectTask::query()->where('subject_type', 'task_subtask')->count());

        $item = WorkItem::query()->where('type', WorkItemType::Subtask)->first();
        $this->assertNotNull($item);
        $this->assertSame($robert->id, $item->assignee_id);
        $this->assertSame('weź klucze', $item->title);

        Notification::assertSentTo($robert, TaskAssigned::class, function (TaskAssigned $notification) use ($robert, $parent): bool {
            $data = $notification->toDatabase($robert);

            return $data['task_url'] === route('tasks.show', $parent)
                && str_contains((string) $data['excerpt'], 'weź klucze');
        });
    }

    public function test_completing_assigned_subtask_closes_work_item(): void
    {
        $robert = User::factory()->create(['name' => 'robert']);
        $parent = ProjectTask::query()->create([
            'name' => 'Przygotowanie wyjazdu',
            'status' => TaskStatus::PENDING,
            'created_by' => $this->user->id,
        ]);

        Livewire::actingAs($this->user)
            ->test(TaskSubtasks::class, ['task' => $parent])
            ->set('newSubtaskName', '@robert weź klucze')
            ->call('addSubtask');

        $subtask = TaskSubtask::query()->where('task_id', $parent->id)->first();

        Livewire::actingAs($this->user)
            ->test(TaskSubtasks::class, ['task' => $parent])
            ->call('toggleSubtask', $subtask->id);

        $this->assertTrue($subtask->fresh()->is_completed);
        $this->assertSame(WorkItemStatus::Completed, WorkItem::query()->where('type', WorkItemType::Subtask)->first()->status);
    }

    public function test_tasks2_lists_the_backlog(): void
    {
        $this->actingAs($this->user);

        ProjectTask::query()->create([
            'name' => 'DR do Berlina',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $this->get(route('tasks.grid'))
            ->assertOk()
            ->assertSee('Zadania')
            ->assertSee('DR do Berlina')
            ->assertSeeLivewire(TasksGrid::class);
    }

    public function test_tasks2_shows_the_type_column(): void
    {
        $this->actingAs($this->user);

        ProjectTask::query()->create([
            'name' => 'DR do Berlina',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $item = WorkItem::query()->where('type', WorkItemType::Task)->first();

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSee('Typ')
            ->assertSee('Zadanie')
            ->assertSeeHtml('bi-check2-square')
            ->assertSeeHtml("toggleExpand({$item->id})")
            ->assertSeeHtml('href="'.e(route('tasks.show', $item->source_id)).'?wi='.$item->id.'"')
            ->assertDontSeeHtml('title="Podgląd"')
            ->assertDontSeeHtml('>Akcje</th>');
    }

    public function test_tasks2_render_query_count_does_not_scale_with_row_count(): void
    {
        // Regression guard for the N+1 where every writable/relocatable check on a row
        // re-fetched the WorkItem from the DB by id instead of reusing the already
        // eager-loaded row object (canEditRow() called once per editable column, per row).
        $this->actingAs($this->user);

        $makeTasks = function (int $count, string $prefix): void {
            for ($i = 0; $i < $count; $i++) {
                ProjectTask::query()->create([
                    'name' => "{$prefix} {$i}",
                    'status' => TaskStatus::PENDING,
                    'assigned_to' => $this->user->id,
                    'created_by' => $this->user->id,
                ]);
            }
        };

        $makeTasks(3, 'Small batch');

        \Illuminate\Support\Facades\DB::flushQueryLog();
        \Illuminate\Support\Facades\DB::enableQueryLog();
        Livewire::actingAs($this->user)->test(TasksGrid::class);
        $smallRenderQueries = count(\Illuminate\Support\Facades\DB::getQueryLog());

        // Row creation triggers its own observers/queries (audit log, WorkItem sync, …) —
        // flush those out so only the render() call itself is measured below.
        $makeTasks(15, 'Big batch');
        \Illuminate\Support\Facades\DB::flushQueryLog();

        Livewire::actingAs($this->user)->test(TasksGrid::class);
        $bigRenderQueries = count(\Illuminate\Support\Facades\DB::getQueryLog());
        \Illuminate\Support\Facades\DB::disableQueryLog();

        $this->assertLessThan(
            5,
            abs($bigRenderQueries - $smallRenderQueries),
            "Rendering with 18 rows used {$bigRenderQueries} queries vs {$smallRenderQueries} for 3 rows — looks like an N+1 regression in TasksGrid::render()."
        );
    }

    public function test_sprint_name_opens_sprint_and_chevron_opens_picker(): void
    {
        $sprint = Sprint::factory()->create(['name' => 'Sprint HQ', 'created_by' => $this->user->id]);
        $task = ProjectTask::query()->create([
            'name' => 'DR do Berlina',
            'sprint_id' => $sprint->id,
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $task->id)
            ->first();

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSeeHtml('href="'.e(route('sprints.show', $sprint)).'"')
            ->assertSeeHtml('Zmień sprint')
            ->assertSeeHtml("pinFilter('filterSprint', '{$sprint->id}')")
            ->assertSee('Sprint HQ')
            ->assertSeeHtml("quickSprintChange({$item->id}, '{$sprint->id}')")
            ->assertSeeHtml("startEdit({$item->id}, 'name'")
            ->assertDontSeeHtml("startEdit({$item->id}, 'sprint'");
    }

    public function test_empty_sprint_cell_opens_sprint_picker(): void
    {
        $task = ProjectTask::query()->create([
            'name' => 'DR do Berlina',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $task->id)
            ->first();

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSeeHtml("quickSprintChange({$item->id}, '')")
            ->assertSeeHtml("pinFilter('filterSprint', 'none')")
            ->assertSee('Poza sprintem')
            ->call('quickSprintChange', $item->id, '')
            ->assertSet('editingField', '');
    }

    public function test_quick_sprint_change_moves_the_task_without_leaving_the_grid(): void
    {
        $from = Sprint::factory()->create(['name' => 'Sprint A', 'created_by' => $this->user->id]);
        $to = Sprint::factory()->create(['name' => 'Sprint B', 'created_by' => $this->user->id]);
        $task = ProjectTask::query()->create([
            'name' => 'DR do Berlina',
            'sprint_id' => $from->id,
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $task->id)
            ->first();

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->call('quickSprintChange', $item->id, (string) $to->id);

        $this->assertSame($to->id, $task->fresh()->sprint_id);
        $this->assertSame($to->id, $item->fresh()->sprint_id);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->call('quickSprintChange', $item->id, '');

        $this->assertNull($task->fresh()->sprint_id);
        $this->assertNull($item->fresh()->sprint_id);
    }

    public function test_category_chip_jumps_to_filter_and_side_pencil_edits(): void
    {
        $task = ProjectTask::query()->create([
            'name' => 'DR do Berlina',
            'category' => 'Wyjazdy',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $task->id)
            ->first();

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSeeHtml("pinFilter('searchCategory', 'Wyjazdy')")
            ->assertSeeHtml("startEdit({$item->id}, 'category'")
            ->call('filterByCategory', 'Wyjazdy')
            ->assertSet('searchCategory', 'Wyjazdy')
            ->call('startEdit', $item->id, 'category')
            ->assertSet('editingField', 'category')
            ->assertSet('editingValue', 'Wyjazdy');
    }

    public function test_empty_category_sprint_and_priority_chips_filter_none(): void
    {
        ProjectTask::query()->create([
            'name' => 'Z kategorią',
            'category' => 'Wyjazdy',
            'priority' => 3,
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $open = ProjectTask::query()->create([
            'name' => 'Bez nic',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $open->getMorphClass())
            ->where('source_id', $open->id)
            ->first();

        $component = Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSeeHtml("pinFilter('searchCategory', '__none__')")
            ->assertSeeHtml("pinFilter('filterSprint', 'none')")
            ->assertSeeHtml("pinFilter('filterPriority', 'none')")
            ->assertSeeHtml("pinFilter('searchCategory', '__none__', 'neq')")
            ->assertSeeHtml("startEdit({$item->id}, 'category'")
            ->call('filterByCategory', '__none__')
            ->assertSet('searchCategory', '__none__')
            ->assertSee('Kategoria: Brak')
            ->assertSee('Bez nic')
            ->assertDontSee('Z kategorią')
            ->assertDispatched('tg-filter-flash');

        $component->call('clearFilters')
            ->call('filterByPriority', 'none')
            ->assertSet('filterPriority', 'none')
            ->assertSee('Priorytet: Brak')
            ->assertSee('Bez nic')
            ->assertDontSee('Z kategorią');

        $component->call('clearFilters')
            ->call('filterBySprint', 'none')
            ->assertSet('filterSprint', 'none')
            ->assertSee('Sprint: Poza sprintem');
    }

    public function test_chip_exclude_pins_neq_and_due_date_filters_on_or_before(): void
    {
        ProjectTask::query()->create([
            'name' => 'Wcześniej',
            'status' => TaskStatus::PENDING,
            'priority' => 3,
            'due_date' => '2026-09-03',
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        ProjectTask::query()->create([
            'name' => 'Bez daty',
            'status' => TaskStatus::PENDING,
            'priority' => 2,
            'due_date' => null,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $later = ProjectTask::query()->create([
            'name' => 'Później',
            'status' => TaskStatus::IN_PROGRESS,
            'priority' => 5,
            'due_date' => '2026-09-20',
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $later->getMorphClass())
            ->where('source_id', $later->id)
            ->first();

        $component = Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSeeHtml("pinFilter('status', 'in_progress', 'neq')")
            ->assertSeeHtml("pinFilter('filterDueDate', '2026-09-20')")
            ->assertSeeHtml("pinFilter('filterDueDate', '2026-09-20', 'neq')")
            ->assertSeeHtml('Pokaż później niż ten dzień')
            ->assertSeeHtml('Klik na dacie: do tego dnia włącznie')
            ->assertSeeHtml("startEdit({$item->id}, 'due_date'")
            ->call('pinFilter', 'status', 'pending', 'neq')
            ->assertSet('selectedStatuses', ['pending'])
            ->assertSet('filterOps.status', 'neq')
            ->assertSee('Status: ≠ Oczekujące')
            ->assertSee('Później')
            ->assertDontSee('Wcześniej');

        $component->call('clearFilters')
            ->call('pinFilter', 'filterDueDate', '2026-09-03', 'eq')
            ->assertSet('filterDueDate', '2026-09-03')
            ->assertSee('Do kiedy: do 03.09.2026')
            ->assertSee('Wcześniej')
            ->assertDontSee('Później')
            ->assertDontSee('Bez daty')
            ->call('clearFilters')
            ->call('pinFilter', 'filterDueDate', '2026-09-03', 'neq')
            ->assertSet('filterDueDate', '2026-09-03')
            ->assertSet('filterOps.filterDueDate', 'neq')
            ->assertSee('Do kiedy: po 03.09.2026')
            ->assertSee('Później')
            ->assertDontSee('Wcześniej')
            ->assertDontSee('Bez daty')
            ->call('startEdit', $item->id, 'due_date')
            ->assertSet('editingField', 'due_date');
    }

    public function test_chip_exclude_appends_additional_not_filters(): void
    {
        ProjectTask::query()->create([
            'name' => 'Karta System',
            'category' => 'System',
            'status' => TaskStatus::PENDING,
            'priority' => 5,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        ProjectTask::query()->create([
            'name' => 'Karta Szkolenia',
            'category' => 'Szkolenia',
            'status' => TaskStatus::IN_PROGRESS,
            'priority' => 4,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        ProjectTask::query()->create([
            'name' => 'Karta Inne',
            'category' => 'Inne',
            'status' => TaskStatus::PENDING,
            'priority' => 3,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $component = Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->call('pinFilter', 'searchCategory', 'System', 'neq')
            ->assertSet('searchCategory', 'System')
            ->assertSet('filterOps.searchCategory', 'neq')
            ->assertSee('Kategoria ≠ System')
            ->assertDontSee('Karta System')
            ->assertSee('Karta Szkolenia')
            ->assertSee('Karta Inne')
            ->call('pinFilter', 'searchCategory', 'Szkolenia', 'neq')
            ->assertSet('searchCategory', 'System|Szkolenia')
            ->assertSee('Kategoria ≠ System, ≠ Szkolenia')
            ->assertDontSee('Karta System')
            ->assertDontSee('Karta Szkolenia')
            ->assertSee('Karta Inne');

        $component->call('clearFilters')
            ->call('pinFilter', 'status', TaskStatus::PENDING->value, 'neq')
            ->assertSet('selectedStatuses', [TaskStatus::PENDING->value])
            ->assertSee('Karta Szkolenia')
            ->assertDontSee('Karta System')
            ->call('pinFilter', 'status', TaskStatus::IN_PROGRESS->value, 'neq')
            ->assertSet('selectedStatuses', [
                TaskStatus::PENDING->value,
                TaskStatus::IN_PROGRESS->value,
            ])
            ->assertSee('Status: ≠ Aktywne')
            ->assertDontSee('Karta System')
            ->assertDontSee('Karta Szkolenia')
            ->assertDontSee('Karta Inne');

        $component->call('clearFilters')
            ->call('pinFilter', 'filterPriority', '5', 'neq')
            ->call('pinFilter', 'filterPriority', '4', 'neq')
            ->assertSet('filterPriority', '5|4')
            ->assertSee('Priorytet ≠ Krytyczny, ≠ Wysoki')
            ->assertSee('Karta Inne')
            ->assertDontSee('Karta System')
            ->assertDontSee('Karta Szkolenia');
    }

    public function test_priority_chip_opens_status_like_picker(): void
    {
        $task = ProjectTask::query()->create([
            'name' => 'DR do Berlina',
            'priority' => 5,
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $task->id)
            ->first();

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSeeHtml("pinFilter('filterPriority', '5')")
            ->assertSeeHtml("quickPriorityChange({$item->id}, '5')")
            ->assertSeeHtml("quickPriorityChange({$item->id}, '')")
            ->call('quickPriorityChange', $item->id, '3');

        $this->assertSame(3, $task->fresh()->priority);
        $this->assertSame(3, $item->fresh()->priority);
    }

    public function test_status_chip_filters_from_body_and_picks_from_chevron(): void
    {
        $task = ProjectTask::query()->create([
            'name' => 'DR do Berlina',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $task->id)
            ->first();

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSeeHtml("pinFilter('status', 'pending')")
            ->assertSeeHtml("quickStatusChange({$item->id}, 'pending')")
            ->call('filterByStatus', 'pending')
            ->assertSet('selectedStatuses', ['pending'])
            ->call('quickStatusChange', $item->id, 'in_progress');

        $this->assertSame(TaskStatus::IN_PROGRESS, $task->fresh()->status);
    }

    public function test_assignee_chip_filters_unassigned_and_picks_from_chevron(): void
    {
        $other = User::factory()->create(['name' => 'Ola Kowalska']);

        $open = ProjectTask::query()->create([
            'name' => 'Bez osoby',
            'status' => TaskStatus::PENDING,
            'assigned_to' => null,
            'created_by' => $this->user->id,
        ]);
        ProjectTask::query()->create([
            'name' => 'Moje zadanie',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $open->getMorphClass())
            ->where('source_id', $open->id)
            ->first();

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSeeHtml("pinFilter('assignedFilter', 'unassigned')")
            ->assertSeeHtml("quickAssigneeChange({$item->id}, '')")
            ->assertSeeHtml("quickAssigneeChange({$item->id}, '{$other->id}')")
            ->call('filterByAssignee', 'unassigned')
            ->assertSet('assignedFilters', ['unassigned'])
            ->assertSee('Bez osoby')
            ->assertDontSee('Moje zadanie')
            ->call('quickAssigneeChange', $item->id, (string) $other->id);

        $this->assertSame($other->id, $open->fresh()->assigned_to);
        $this->assertSame($other->id, $item->fresh()->assignee_id);
    }

    public function test_subtask_row_uses_binary_status_without_in_progress(): void
    {
        $parent = ProjectTask::query()->create([
            'name' => 'Przygotowanie wyjazdu',
            'status' => TaskStatus::PENDING,
            'created_by' => $this->user->id,
        ]);

        TaskSubtask::query()->create([
            'task_id' => $parent->id,
            'name' => 'weź klucze',
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $item = WorkItem::query()->where('type', WorkItemType::Subtask)->first();
        $this->assertNotNull($item);
        $this->assertSame(\App\WorkItems\StatusWidget::BinarySelect, $item->statusWidget());

        $html = Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSee('Oczekujące')
            ->assertSee('Podzadanie')
            ->html();

        $this->assertStringContainsString('tg-status-badge', $html);
        $this->assertStringContainsString("quickStatusChange({$item->id}, 'pending')", $html);
        $this->assertStringContainsString("quickStatusChange({$item->id}, 'completed')", $html);
        $this->assertStringNotContainsString("quickStatusChange({$item->id}, 'in_progress')", $html);
        $this->assertStringNotContainsString("quickStatusChange({$item->id}, 'cancelled')", $html);
        $this->assertStringNotContainsString("startEdit({$item->id}, 'sprint')", $html);
        $this->assertStringNotContainsString("startEdit({$item->id}, 'category')", $html);
        $this->assertStringNotContainsString("quickSprintChange({$item->id}", $html);
        $this->assertStringNotContainsString("quickPriorityChange({$item->id}", $html);
        $this->assertStringNotContainsString("toggleExpand({$item->id})", $html);
        $this->assertStringNotContainsString('W zadaniu:', $html);
    }

    public function test_subtask_inherits_sprint_and_category_from_parent(): void
    {
        $sprint = Sprint::factory()->create(['name' => 'Sprint HQ', 'created_by' => $this->user->id]);
        $parent = ProjectTask::query()->create([
            'name' => 'Przygotowanie wyjazdu',
            'category' => 'Logistyka',
            'sprint_id' => $sprint->id,
            'status' => TaskStatus::PENDING,
            'created_by' => $this->user->id,
        ]);

        TaskSubtask::query()->create([
            'task_id' => $parent->id,
            'name' => 'weź klucze',
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $item = WorkItem::query()->where('type', WorkItemType::Subtask)->first();
        $this->assertNotNull($item);
        $this->assertSame('Logistyka', $item->category);
        $this->assertSame($sprint->id, $item->sprint_id);
        $this->assertTrue($item->supports('category'));
        $this->assertTrue($item->supports('sprint'));
        $this->assertFalse($item->writable('category'));
        $this->assertFalse($item->writable('sprint'));

        $parent->update(['category' => 'Magazyn', 'sprint_id' => null]);

        $item = $item->fresh();
        $this->assertSame('Magazyn', $item->category);
        $this->assertNull($item->sprint_id);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertSee('weź klucze')
            ->assertSee('Magazyn')
            ->assertDontSeeHtml("startEdit({$item->id}, 'category')")
            ->assertDontSeeHtml("startEdit({$item->id}, 'sprint')")
            ->assertDontSeeHtml("quickSprintChange({$item->id}");
    }

    public function test_partial_dispatch_work_item_is_completed_and_hidden_from_active_grid(): void
    {
        $dispatch = WarehouseDispatch::factory()->create([
            'status' => WarehouseDispatch::STATUS_PARTIAL,
            'issued_at' => now(),
            'issued_by' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $item = WorkItem::query()->where('type', WorkItemType::Dispatch)->first();
        $this->assertNotNull($item);
        $this->assertSame(WorkItemStatus::Completed, $item->status);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->assertDontSee($dispatch->number);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->set('status', 'all')
            ->assertSee('Częściowo wydane')
            ->assertSee('Kompletacja')
            ->assertDontSeeHtml("toggleExpand({$item->id})")
            ->call('quickStatusChange', $item->id, 'completed')
            ->assertDontSee('Status zaktualizowany.');

        $this->assertSame(WorkItemStatus::Completed, $item->fresh()->status);
        $this->assertSame(WarehouseDispatch::STATUS_PARTIAL, $dispatch->fresh()->status);
    }

    public function test_category_drag_updates_a_task_and_noops_a_dispatch(): void
    {
        $task = ProjectTask::query()->create([
            'name' => 'Do przeniesienia',
            'category' => 'A',
            'status' => TaskStatus::PENDING,
            'created_by' => $this->user->id,
        ]);
        $taskItem = WorkItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $task->id)
            ->first();

        $dispatch = WarehouseDispatch::factory()->create([
            'status' => WarehouseDispatch::STATUS_RESERVED,
            'issued_at' => null,
            'issued_by' => null,
            'created_by' => $this->user->id,
        ]);
        $dispatchItem = WorkItem::query()
            ->where('source_type', $dispatch->getMorphClass())
            ->where('source_id', $dispatch->id)
            ->first();

        $this->assertNotNull($taskItem);
        $this->assertNotNull($dispatchItem);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->set('groupBy', 'category')
            ->call('moveTaskToGroup', $taskItem->id, 'B')
            ->assertSee('Zadanie przeniesione.')
            ->call('moveTaskToGroup', $dispatchItem->id, 'B')
            ->assertSee('Tej pozycji nie przenosi się w tej grupie.');

        $this->assertSame('B', $task->fresh()->category);
        $this->assertSame('B', $taskItem->fresh()->category);
        $this->assertNull($dispatchItem->fresh()->category);
    }

    public function test_subtask_has_no_status_grip_and_dropping_in_progress_does_nothing(): void
    {
        $robert = User::factory()->create(['name' => 'robert']);
        $parent = ProjectTask::query()->create([
            'name' => 'Przygotowanie wyjazdu',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        TaskSubtask::query()->create([
            'task_id' => $parent->id,
            'name' => 'weź klucze',
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $taskItem = WorkItem::query()->where('type', WorkItemType::Task)->first();
        $subtaskItem = WorkItem::query()->where('type', WorkItemType::Subtask)->first();
        $this->assertNotNull($taskItem);
        $this->assertNotNull($subtaskItem);
        $this->assertTrue($taskItem->relocatable('status'));
        $this->assertFalse($subtaskItem->relocatable('status'));
        $this->assertTrue($subtaskItem->relocatable('assigned_to'));

        $html = Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->set('groupBy', 'status')
            ->html();

        $this->assertStringContainsString('id: '.$taskItem->id.', fromGroup', $html);
        $this->assertStringNotContainsString('id: '.$subtaskItem->id.', fromGroup', $html);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->set('groupBy', 'status')
            ->call('moveTaskToGroup', $subtaskItem->id, TaskStatus::IN_PROGRESS->value)
            ->assertSee('Tej pozycji nie przenosi się w tej grupie.');

        $this->assertSame(WorkItemStatus::Pending, $subtaskItem->fresh()->status);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->set('groupBy', 'assigned_to')
            ->call('moveTaskToGroup', $subtaskItem->id, (string) $robert->id)
            ->assertSee('Zadanie przeniesione.');

        $this->assertSame($robert->id, $subtaskItem->fresh()->assignee_id);
    }

    public function test_append_query_keeps_existing_fragment(): void
    {
        $this->assertSame(
            'https://example.test/projects/1?wi=5#comment-9',
            WorkItemListNavigator::appendQuery('https://example.test/projects/1#comment-9', ['wi' => '5'])
        );
    }

    public function test_grid_remembers_list_order_and_show_page_links_to_neighbors(): void
    {
        $this->actingAs($this->user);

        $older = ProjectTask::query()->create([
            'name' => 'Nav starsze',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
            'created_at' => now()->subDay(),
        ]);
        $newer = ProjectTask::query()->create([
            'name' => 'Nav nowsze',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        Livewire::actingAs($this->user)->test(TasksGrid::class);

        $olderItem = WorkItem::query()
            ->where('source_type', $older->getMorphClass())
            ->where('source_id', $older->id)
            ->first();
        $newerItem = WorkItem::query()
            ->where('source_type', $newer->getMorphClass())
            ->where('source_id', $newer->id)
            ->first();

        $this->assertNotNull($olderItem);
        $this->assertNotNull($newerItem);

        $ids = WorkItemListNavigator::ids();
        $this->assertContains((int) $olderItem->id, $ids);
        $this->assertContains((int) $newerItem->id, $ids);
        $this->assertGreaterThanOrEqual(2, count($ids));

        $firstId = $ids[0];
        $secondId = $ids[1];
        $first = WorkItem::query()->with('source')->findOrFail($firstId);
        $second = WorkItem::query()->with('source')->findOrFail($secondId);

        $response = $this->get(WorkItemListNavigator::itemUrl($first));
        $response->assertOk()
            ->assertSee('Nawigacja po liście backlogu', false)
            ->assertSee('Następne')
            ->assertSee('Poprzednie')
            ->assertSee('1 / '.count($ids), false);
        $this->assertStringContainsString(
            'href="'.e(WorkItemListNavigator::itemUrl($second)).'"',
            $response->getContent()
        );

        $this->get(route('tasks.show', $newer))
            ->assertOk()
            ->assertDontSee('Nawigacja po liście backlogu', false);
    }

    public function test_neighbors_are_hidden_when_the_list_has_one_item(): void
    {
        $this->actingAs($this->user);

        $task = ProjectTask::query()->create([
            'name' => 'Samotne',
            'status' => TaskStatus::PENDING,
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);
        $item = WorkItem::query()
            ->where('source_type', $task->getMorphClass())
            ->where('source_id', $task->id)
            ->first();

        WorkItemListNavigator::remember([(int) $item->id]);

        $this->get(WorkItemListNavigator::itemUrl($item))
            ->assertOk()
            ->assertDontSee('Nawigacja po liście backlogu', false);
    }

    public function test_grid_moves_subtask_when_drop_target_is_a_work_item_id(): void
    {
        $this->actingAs($this->user);

        $padding = ProjectTask::query()->create([
            'name' => 'Padding',
            'status' => TaskStatus::PENDING,
            'created_by' => $this->user->id,
        ]);
        TaskSubtask::query()->create([
            'task_id' => $padding->id,
            'name' => 'Osobne WI',
            'assigned_to' => $this->user->id,
            'created_by' => $this->user->id,
        ]);

        $source = ProjectTask::query()->create([
            'name' => 'Źródło',
            'status' => TaskStatus::PENDING,
            'created_by' => $this->user->id,
        ]);
        $target = ProjectTask::query()->create([
            'name' => 'Cel',
            'status' => TaskStatus::PENDING,
            'created_by' => $this->user->id,
        ]);
        $subtask = TaskSubtask::query()->create([
            'task_id' => $source->id,
            'name' => 'Przenieś mnie',
            'created_by' => $this->user->id,
        ]);

        $targetItem = WorkItem::query()
            ->where('source_type', $target->getMorphClass())
            ->where('source_id', $target->id)
            ->first();

        $this->assertNotNull($targetItem);
        $this->assertNotSame($target->id, $targetItem->id);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->call('moveSubtask', $subtask->id, $targetItem->id)
            ->assertHasNoErrors()
            ->assertSet('flash', 'Podzadanie przeniesione.');

        $this->assertSame($target->id, $subtask->fresh()->task_id);
        $this->assertDatabaseHas('task_subtask_events', [
            'subtask_id' => $subtask->id,
            'event' => 'moved',
        ]);
    }

    public function test_grid_does_not_move_subtask_onto_a_procedure_row(): void
    {
        $this->actingAs($this->user);

        $source = ProjectTask::query()->create([
            'name' => 'Źródło',
            'status' => TaskStatus::PENDING,
            'created_by' => $this->user->id,
        ]);
        $subtask = TaskSubtask::query()->create([
            'task_id' => $source->id,
            'name' => 'Nie na procedurę',
            'created_by' => $this->user->id,
        ]);

        $template = ProcedureTemplate::query()->create([
            'name' => 'Onboarding',
            'created_by' => $this->user->id,
            'definition' => $this->linearProcedureDefinition(),
        ]);
        $run = app(ProcedureRunService::class)->startRun($template, [
            'name_suffix' => 'Jan',
            'assigned_to' => $this->user->id,
        ]);
        $procedureItem = WorkItem::query()->where('type', WorkItemType::ProcedureRun)->first();

        $this->assertNotNull($procedureItem);
        $this->assertNotNull($run->task);

        Livewire::actingAs($this->user)
            ->test(TasksGrid::class)
            ->call('moveSubtask', $subtask->id, $procedureItem->id)
            ->assertSet('flash', 'Podzadania można przenosić tylko na zadania.');

        $this->assertSame($source->id, $subtask->fresh()->task_id);
        $this->assertSame(0, $run->task->subtasks()->count());
    }

    /** @return array{nodes: list<array<string, mixed>>, edges: list<array<string, mixed>>} */
    private function linearProcedureDefinition(): array
    {
        return [
            'nodes' => [
                ['id' => 'start-1', 'type' => 'start', 'name' => 'Start'],
                ['id' => 'step-1', 'type' => 'task', 'name' => 'Krok'],
                ['id' => 'end-1', 'type' => 'end', 'name' => 'Koniec'],
            ],
            'edges' => [
                ['id' => 'e1', 'from' => 'start-1', 'to' => 'step-1'],
                ['id' => 'e2', 'from' => 'step-1', 'to' => 'end-1'],
            ],
        ];
    }
}
