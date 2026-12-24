<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Project;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Services\TaskDashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class TaskDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function userWith(array $permissions): User
    {
        $slug = 'dashboard-test-'.Role::count();
        Role::create(['name' => $slug, 'slug' => $slug, 'permissions' => $permissions, 'is_active' => true]);
        return User::factory()->create(['role' => $slug]);
    }

    private function group(User $creator): Group
    {
        return Group::create(['name' => 'Grupo '.$creator->id, 'created_by' => $creator->id, 'status' => 'active']);
    }

    private function project(User $creator, Group $group, array $extra = []): Project
    {
        return Project::create(array_replace(['name' => 'Proyecto '.Project::count(), 'created_by' => $creator->id,
            'group_id' => $group->id, 'area' => 'TI', 'status' => 'en_progreso', 'start_date' => '2020-01-01', 'end_date' => '2030-12-31'], $extra));
    }

    private function activity(User $creator, Project $project, User $assignee, array $extra = []): Task
    {
        $task = Task::create(array_replace(['title' => 'Actividad '.Task::count(), 'created_by' => $creator->id,
            'group_id' => $project->group_id, 'project_id' => $project->id, 'start_date' => '2020-02-01',
            'end_date' => '2020-02-04', 'status' => 'asignada', 'progress' => 40, 'priority' => 'media'], $extra));
        $task->assignees()->attach($assignee->id);
        return $task;
    }

    private function scopedFixture(): array
    {
        $reader = $this->userWith(['group_tasks.view', 'group_tasks.projects.view', 'group_tasks.export']);
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $group = $this->group($owner);
        foreach ([$reader, $owner, $other] as $member) $group->users()->attach($member->id, ['is_active' => true, 'member_type' => 'member', 'assigned_by' => $owner->id, 'joined_at' => now()]);
        $project = $this->project($owner, $group, ['name' => 'Proyecto compartido']);
        $mine = $this->activity($owner, $project, $reader, ['title' => 'Solo mi actividad']);
        $foreign = $this->activity($owner, $project, $other, ['title' => 'Actividad confidencial de otro', 'progress' => 100, 'status' => 'finalizada']);
        $foreignProject = $this->project($owner, $group, ['name' => 'Proyecto exclusivo de otro']);
        $this->activity($owner, $foreignProject, $other, ['title' => 'Actividad de proyecto ajeno']);
        return compact('reader', 'owner', 'other', 'group', 'project', 'mine', 'foreign', 'foreignProject');
    }

    public function test_module_opens_dashboard_and_list_remains_available(): void
    {
        $f = $this->scopedFixture();
        $this->actingAs($f['reader'])->get(route('tasks.index'))->assertOk()->assertViewIs('tasks.dashboard')->assertSee('Panorama del equipo');
        $this->get(route('tasks.list'))->assertOk()->assertViewIs('tasks.index');
    }

    public function test_dashboard_counts_and_project_progress_exclude_foreign_assignments_in_same_group(): void
    {
        $f = $this->scopedFixture();
        $this->actingAs($f['reader'])->get(route('tasks.index'))->assertOk()
            ->assertDontSee($f['foreign']->title)->assertDontSee($f['foreignProject']->name)
            ->assertViewHas('summary', fn ($s) => $s['total_projects'] === 1 && $s['total_activities'] === 1 && $s['overdue'] === 1 && $s['average_progress'] === 40.0)
            ->assertViewHas('projects', fn ($p) => $p->total() === 1 && (int) $p->first()->activity_count === 1 && (float) $p->first()->average_progress === 40.0);
        $this->get(route('tasks.projects.index'))->assertDontSee($f['foreignProject']->name);
        $this->get(route('tasks.calendar'))->assertDontSee($f['foreignProject']->name);
    }

    public function test_foreign_project_id_cannot_leak_through_dashboard_or_report_filters(): void
    {
        $f = $this->scopedFixture();
        $filters = ['project_id' => $f['foreignProject']->id];
        $this->actingAs($f['reader'])->get(route('tasks.index', $filters))->assertOk()
            ->assertDontSee($f['foreignProject']->name)
            ->assertViewHas('summary', fn ($s) => $s['total_projects'] === 0 && $s['total_activities'] === 0);
        $labels = app(TaskDashboardService::class)->filterLabels($f['reader'], $filters);
        $this->assertStringNotContainsString($f['foreignProject']->name, implode(' ', $labels));
        $this->get(route('tasks.show', $f['foreign']))->assertForbidden();
    }

    public function test_managed_group_permission_sees_only_managed_group_and_global_view_sees_all(): void
    {
        $f = $this->scopedFixture();
        $manager = $this->userWith(['group_tasks.view_group', 'group_tasks.projects.view']);
        $f['group']->users()->attach($manager->id, ['is_active' => true, 'member_type' => 'manager', 'assigned_by' => $f['owner']->id, 'joined_at' => now()]);
        $outside = $this->project($f['owner'], $this->group($f['other']), ['name' => 'Fuera del grupo administrado']);
        $this->activity($f['owner'], $outside, $f['other']);
        $this->actingAs($manager)->get(route('tasks.index'))->assertOk()->assertDontSee($outside->name)
            ->assertViewHas('summary', fn ($s) => $s['total_activities'] === 3 && $s['total_projects'] === 2);
        $global = $this->userWith(['group_tasks.view_all', 'group_tasks.projects.view']);
        $this->actingAs($global)->get(route('tasks.index'))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['total_activities'] === 4 && $s['total_projects'] === 3);
    }

    public function test_project_sections_require_project_permission_and_export_requires_its_own_permission(): void
    {
        $f = $this->scopedFixture();
        $f['reader']->roleObject->update(['permissions' => ['group_tasks.view']]);
        $this->actingAs($f['reader'])->get(route('tasks.index'))->assertOk()->assertDontSee('Seguimiento de proyectos')->assertDontSee('Descargar Excel');
        foreach (['xlsx', 'pdf'] as $format) $this->get(route('tasks.report', compact('format')))->assertForbidden();
        $exportOnly = $this->userWith(['group_tasks.export']);
        $this->actingAs($exportOnly)->get(route('tasks.report', ['format' => 'xlsx']))->assertForbidden();
    }

    public function test_date_overlap_person_and_status_filters_apply_to_dashboard_and_export_queries(): void
    {
        $f = $this->scopedFixture();
        $service = app(TaskDashboardService::class);
        $filters = ['date_from' => '2020-02-02', 'date_to' => '2020-02-03', 'assignee' => $f['reader']->name.' '.$f['reader']->last_name, 'activity_status' => 'asignada'];
        $this->actingAs($f['reader'])->get(route('tasks.index', $filters))->assertOk()->assertViewHas('summary', fn ($s) => $s['total_activities'] === 1);
        $report = $service->report($f['reader'], $filters);
        $this->assertSame([$f['mine']->id], $report['activities']->modelKeys());
        $this->assertSame(1, $report['projects']->count());
        $this->assertSame(0, $service->summary($f['reader'], ['date_from' => '2020-02-05'])['total_activities']);
        $this->assertSame(0, $service->summary($f['reader'], ['project_status' => 'finalizado'])['total_activities']);
        $this->getJson(route('tasks.index', ['date_from' => '2026-01-02', 'date_to' => '2026-01-01']))->assertUnprocessable();
        $this->getJson(route('tasks.report', ['format' => 'bad']))->assertUnprocessable();
    }

    public function test_all_states_are_counted_and_closed_tasks_are_not_overdue(): void
    {
        $user = User::factory()->create(['role' => 'superadmin']);
        $project = $this->project($user, $this->group($user));
        foreach (array_keys(Task::STATUSES) as $status) $this->activity($user, $project, $user, ['status' => $status]);
        $summary = app(TaskDashboardService::class)->summary($user, []);
        $this->assertSame(10, $summary['total_activities']);
        $this->assertSame(2, $summary['completed']);
        $this->assertSame(6, $summary['overdue']);
        foreach ($summary['activity_states'] as $state) $this->assertSame(1, $state['count']);
    }

    public function test_excel_contains_only_visible_data_and_never_evaluates_user_text_as_formulas(): void
    {
        $f = $this->scopedFixture();
        $f['mine']->update(['title' => '=1+1']);
        $response = $this->actingAs($f['reader'])->get(route('tasks.report', ['format' => 'xlsx']))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'task-report-');
        try {
            file_put_contents($path, $response->streamedContent());
            $book = IOFactory::load($path);
            $sheet = $book->getSheetByName('Actividades');
            $this->assertSame('=1+1', $sheet->getCell('B7')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B7')->getDataType());
            $this->assertSame(7, $sheet->getHighestDataRow());
            $this->assertStringNotContainsString($f['foreign']->title, json_encode($sheet->toArray()));
            $this->assertSame(1, $book->getSheetByName('Proyectos')->getCell('H7')->getValue());
            $book->disconnectWorksheets();
        } finally { unlink($path); }
    }

    public function test_project_cards_are_paginated_but_report_contains_all_matching_projects(): void
    {
        $user = User::factory()->create(['role' => 'superadmin']);
        $group = $this->group($user);
        for ($i = 0; $i < 8; $i++) $this->project($user, $group);
        $this->actingAs($user)->get(route('tasks.index'))->assertOk()->assertViewHas('projects', fn ($projects) => $projects->count() === 6 && $projects->total() === 8);
        $data = app(TaskDashboardService::class)->report($user, []);
        $this->assertCount(8, $data['projects']);
    }

    public function test_pdf_is_generated_and_its_template_does_not_contain_foreign_data(): void
    {
        $f = $this->scopedFixture();
        $response = $this->actingAs($f['reader'])->get(route('tasks.report', ['format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $data = app(TaskDashboardService::class)->report($f['reader'], []);
        $html = view('tasks.report-pdf', $data + ['logo' => '', 'filterLabels' => []])->render();
        $this->assertStringNotContainsString($f['foreign']->title, $html);
        $this->assertStringNotContainsString($f['foreignProject']->name, $html);
    }

    public function test_empty_dashboard_and_reports_render_without_division_errors(): void
    {
        $user = $this->userWith(['group_tasks.view', 'group_tasks.projects.view', 'group_tasks.export']);
        $this->actingAs($user)->get(route('tasks.index'))->assertOk()->assertSee('No hay proyectos para estos filtros.');
        foreach (['pdf', 'xlsx'] as $format) $this->get(route('tasks.report', compact('format')))->assertOk();
    }

    private function links(string $html, string $xpath): array
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try { $document->loadHTML('<?xml encoding="UTF-8">'.$html); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        $nodes = (new \DOMXPath($document))->query($xpath);
        return array_map(fn ($node) => $node->getAttribute('href'), iterator_to_array($nodes));
    }

    private function cardLink(string $html, string $card): string
    {
        $links = $this->links($html, '//a[@data-card="'.$card.'"]');
        $this->assertCount(1, $links);
        return $links[0];
    }

    public function test_kpi_cards_open_the_exact_filtered_records_in_the_destination_lists(): void
    {
        $f = $this->scopedFixture();
        $f['reader']->update(['name' => 'Lucia', 'last_name' => 'Pardo']);
        $completed = $this->activity($f['owner'], $f['project'], $f['reader'], ['status' => 'completada', 'progress' => 100]);
        $finalized = $this->activity($f['owner'], $f['project'], $f['reader'], ['status' => 'finalizada', 'progress' => 100]);
        $cancelled = $this->activity($f['owner'], $f['project'], $f['reader'], ['status' => 'cancelada', 'progress' => 0]);
        $archived = $this->activity($f['owner'], $f['project'], $f['reader'], ['status' => 'archivada', 'progress' => 100]);
        $outside = $this->project($f['owner'], $this->group($f['other']));
        $this->activity($f['owner'], $outside, $f['reader']);
        $filters = ['project_id' => $f['project']->id, 'group_id' => $f['group']->id,
            'assignee' => 'Lucia Pardo', 'date_from' => '2020-02-01', 'date_to' => '2020-02-04', 'project_status' => 'en_progreso'];
        $dashboard = $this->actingAs($f['reader'])->get(route('tasks.index', $filters))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['total_activities'] === 5 && $s['overdue'] === 1 && $s['average_progress'] === 80.0);
        $html = $dashboard->getContent();
        $expected = [
            'activities' => [$f['mine']->id, $completed->id, $finalized->id, $cancelled->id, $archived->id],
            'progress' => [$f['mine']->id, $completed->id, $finalized->id],
            'overdue' => [$f['mine']->id],
        ];
        foreach ($expected as $card => $ids) {
            $url = $this->cardLink($html, $card);
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            foreach ($filters as $key => $value) $this->assertSame((string) $value, (string) $query[$key]);
            $response = $this->get($url)->assertOk()->assertViewIs('tasks.index');
            $this->assertEqualsCanonicalizing($ids, $response->viewData('tasks')->modelKeys());
        }
        $projects = $this->get($this->cardLink($html, 'projects'))->assertOk()->assertViewIs('tasks.projects.index')->viewData('projects');
        $this->assertSame([$f['project']->id], $projects->modelKeys());
        $this->assertSame(5, (int) $projects->first()->tasks_count);
        $projectCardLink = $this->links($html, '//a[contains(@class,"dash-project-primary")]')[0];
        $this->get($projectCardLink)->assertOk()->assertViewHas('tasks', fn ($tasks) => $tasks->total() === 5);
    }

    public function test_completed_card_includes_both_completed_statuses_without_extra_permissions(): void
    {
        $f = $this->scopedFixture();
        $f['reader']->roleObject->update(['permissions' => ['group_tasks.view']]);
        $completed = $this->activity($f['owner'], $f['project'], $f['reader'], ['status' => 'completada']);
        $finalized = $this->activity($f['owner'], $f['project'], $f['reader'], ['status' => 'finalizada']);
        $html = $this->actingAs($f['reader'])->get(route('tasks.index'))->assertOk()->getContent();
        $response = $this->get($this->cardLink($html, 'completed'))->assertOk();
        $this->assertEqualsCanonicalizing([$completed->id, $finalized->id], $response->viewData('tasks')->modelKeys());
        $this->get(route('tasks.projects.index'))->assertForbidden();
    }

    public function test_zero_kpi_results_stay_empty_when_combined_with_an_existing_status_filter(): void
    {
        $f = $this->scopedFixture();
        $this->activity($f['owner'], $f['project'], $f['reader'], ['status' => 'cancelada']);
        $html = $this->actingAs($f['reader'])->get(route('tasks.index', ['activity_status' => 'cancelada']))->assertOk()->getContent();
        foreach (['overdue', 'progress'] as $card) {
            $this->get($this->cardLink($html, $card))->assertOk()->assertViewHas('tasks', fn ($tasks) => $tasks->isEmpty());
        }
    }

    public function test_each_state_card_opens_its_own_state_and_never_foreign_assignments(): void
    {
        $f = $this->scopedFixture();
        foreach (array_keys(Task::STATUSES) as $status) $this->activity($f['owner'], $f['project'], $f['reader'], compact('status'));
        foreach (array_keys(Project::STATUSES) as $status) {
            $project = $this->project($f['owner'], $f['group'], compact('status'));
            $this->activity($f['owner'], $project, $f['reader']);
        }
        $html = $this->actingAs($f['reader'])->get(route('tasks.index'))->assertOk()->getContent();
        $links = $this->links($html, '//div[contains(@class,"dash-activity-states")]/a');
        $this->assertCount(10, $links);
        foreach ($links as $url) {
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            $tasks = $this->get($url)->assertOk()->viewData('tasks');
            $expected = Task::visibleFor($f['reader'])->where('status', $query['status'])->pluck('id')->all();
            $this->assertEqualsCanonicalizing($expected, $tasks->modelKeys());
        }
        $links = $this->links($html, '//div[contains(@class,"dash-project-states")]/a');
        $this->assertCount(5, $links);
        foreach ($links as $url) {
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            $projects = $this->get($url)->assertOk()->viewData('projects');
            $expected = Project::visibleFor($f['reader'])->where('status', $query['status'])->pluck('id')->all();
            $this->assertEqualsCanonicalizing($expected, $projects->modelKeys());
        }
    }

    public function test_project_list_preserves_activity_and_period_filters_when_submitted_again(): void
    {
        $f = $this->scopedFixture();
        $filters = ['assignee' => trim($f['reader']->name.' '.$f['reader']->last_name),
            'activity_status' => 'asignada', 'date_from' => '2020-02-01', 'date_to' => '2020-02-04'];
        $response = $this->actingAs($f['reader'])->get(route('tasks.projects.index', $filters + ['status' => 'en_progreso']))->assertOk();
        $this->assertEquals($filters, $response->viewData('contextFilters'));
        $this->assertSame([$f['project']->id], $response->viewData('projects')->modelKeys());
        $this->assertSame(1, (int) $response->viewData('projects')->first()->tasks_count);
        $this->get(route('tasks.projects.index', $response->viewData('contextFilters') + ['status' => '', 'search' => 'compartido']))
            ->assertOk()->assertViewHas('projects', fn ($projects) => $projects->total() === 1);
        $this->getJson(route('tasks.list', ['activity_scope' => 'unknown']))->assertUnprocessable();
    }
}
