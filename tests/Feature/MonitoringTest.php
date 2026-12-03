<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_user_can_download_the_form_builder_template(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get(route('projects.formBuilderTemplate'))
            ->assertOk()
            ->assertDownload('Template-Form-Builder.xlsx')
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    #[TestWith(['projects.formBuilderTemplate'])]
    #[TestWith(['projects.formBuilderExample'])]
    public function test_form_builder_download_requires_a_verified_account(string $route): void
    {
        $url = route($route);

        $this->get($url)->assertRedirectToRoute('login');

        $this->actingAs(User::factory()->unverified()->create());

        $this->get($url)->assertRedirectToRoute('verification.notice');
    }

    private function vessel(string $code, ?int $source = null): int
    {
        $this->post(route('projects.store'), ['code' => $code, 'name' => $code, 'owner' => 'Owner', 'yard' => 'Galangan', 'start' => '2026-01-01', 'end' => '2026-12-31', 'source' => $source])->assertSessionHasNoErrors();

        return DB::table('projects')->where('code', $code)->value('id');
    }

    private function row(string $name, int $weight): array
    {
        return ['id' => (string) Str::uuid(), 'name' => $name, 'weight' => $weight];
    }

    public function test_owner_can_edit_project_identity_without_changing_monitoring_data(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $project = $this->vessel('Tug');
        DB::table('projects')->where('id', $project)->update(['is_demo' => true]);

        $item = $this->row('Lambung', 100);
        $stage = $this->row('Pengecatan', 100);
        $group = ['id' => (string) Str::uuid(), 'name' => 'Pengecatan', 'items' => [$item], 'stages' => [$stage]];
        $this->put(route('projects.formBuilder.update', $project), ['groups' => [$group], 'publish' => true])->assertSessionHasNoErrors();
        $this->post(route('projects.period', $project), ['start' => '2026-01-01', 'end' => '2026-01-07', 'target' => 20])->assertSessionHasNoErrors();
        $period = DB::table('report_periods')->value('id');
        $this->patch(route('projects.update', [$project, $period]), ['item' => $item['id'], 'stage' => $stage['id'], 'value' => 15])->assertSessionHasNoErrors();
        $this->approvePendingSubmissions();

        $this->get(route('projects.edit', $project))->assertInertia(fn (Assert $page) => $page
            ->component('projects/edit')
            ->where('project.id', $project)
            ->where('project.code', 'Tug')
            ->where('project.name', 'Tug')
            ->where('project.yard', 'Galangan')
            ->where('project.owner', 'Owner')
            ->where('project.start', '2026-01-01')
            ->where('project.end', '2026-12-31'));

        $identity = ['code' => 'Tug-02', 'name' => 'Kapal Tunda', 'owner' => 'PT Owner', 'yard' => 'Galangan Baru', 'start' => '2026-02-01', 'end' => '2026-02-01'];
        $summary = route('workspace', ['section' => 'ringkasan', 'project' => $project]);
        $this->from(route('projects.edit', $project))
            ->patch(route('projects.updateIdentity', $project), $identity + ['user_id' => User::factory()->create()->id, 'is_demo' => false, 'draft' => '[]'])
            ->assertRedirect($summary)
            ->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Perubahan proyek disimpan.']);

        $this->assertDatabaseHas('projects', $identity + ['id' => $project, 'user_id' => $owner->id, 'is_demo' => true]);
        $this->get($summary)->assertInertia(fn (Assert $page) => $page
            ->where('project.name', 'Kapal Tunda')
            ->where('projects.0.name', 'Kapal Tunda')
            ->where('draft.0.id', $group['id'])
            ->where('revision', 1)
            ->where('period.id', $period)
            ->where('period.start', '2026-01-01')
            ->where('period.end', '2026-01-07')
            ->where('report.actual', 15));
    }

    public function test_project_identity_validates_dates_and_code_within_the_owner_scope(): void
    {
        $this->actingAs(User::factory()->create());
        $this->vessel('Shared');
        $this->actingAs(User::factory()->create());
        $project = $this->vessel('Tug');
        $this->vessel('Ferry');
        $edit = route('projects.edit', $project);
        $update = route('projects.updateIdentity', $project);
        $identity = ['code' => 'Tug', 'name' => 'Kapal Tunda', 'owner' => 'PT Owner', 'yard' => 'Galangan', 'start' => '2026-01-01', 'end' => '2026-12-31'];

        $this->from($edit)->patch($update, array_replace($identity, ['code' => 'Ferry', 'end' => '2025-12-31']))
            ->assertRedirect($edit)
            ->assertSessionHasErrors(['code', 'end']);
        $this->assertDatabaseHas('projects', ['id' => $project, 'code' => 'Tug', 'name' => 'Tug', 'end' => '2026-12-31']);

        $this->from($edit)->patch($update, $identity)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', ['id' => $project, 'code' => 'Tug', 'name' => 'Kapal Tunda']);

        $this->from($edit)->patch($update, array_replace($identity, ['code' => 'Shared']))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('projects', ['id' => $project, 'code' => 'Shared']);
    }

    public function test_project_identity_routes_require_ownership(): void
    {
        $this->actingAs(User::factory()->create());
        $project = $this->vessel('Tug');
        $this->actingAs(User::factory()->create());

        $this->get(route('projects.edit', $project))->assertNotFound();
        $this->patch(route('projects.updateIdentity', $project), [])->assertNotFound();
        $this->get(route('projects.edit', $project + 1))->assertNotFound();
        $this->patch(route('projects.updateIdentity', $project + 1), [])->assertNotFound();
    }

    public function test_project_baselines_measurements_and_history_are_isolated(): void
    {
        $this->actingAs(User::factory()->create());
        $a = $this->vessel('Tug');
        $item = $this->row('Lambung', 10);
        $prep = $this->row('Persiapan', 60);
        $paint = $this->row('Pengecatan', 40);
        $group = ['id' => (string) Str::uuid(), 'name' => 'Painting', 'items' => [$item], 'stages' => [$prep, $paint]];
        $structure = route('projects.formBuilder.update', $a);
        $this->put($structure, ['groups' => [$group]])->assertSessionHasNoErrors();
        $this->put($structure, ['groups' => [$group], 'publish' => true])->assertSessionHasErrors('groups');
        $group['items'][] = $this->row('Dek', 90);
        $bad = $group;
        $bad['stages'] = [$prep];
        $this->put($structure, ['groups' => [$bad], 'publish' => true])->assertSessionHasErrors('groups');
        $this->put($structure, ['groups' => [$group], 'publish' => true])->assertSessionHasNoErrors();
        $week = ['start' => '2026-01-01', 'end' => '2026-01-07', 'target' => 20];
        $this->post(route('projects.period', $a), $week)->assertSessionHasNoErrors();
        $p = DB::table('report_periods')->value('id');
        $url = route('projects.update', [$a, $p]);
        $summary = route('dashboard', ['project' => $a, 'period' => $p]);
        $this->get($summary)->assertInertia(fn (Assert $page) => $page->where('report.actual', null));
        $this->patch($url, ['item' => $item['id'], 'stage' => $prep['id'], 'value' => 0])->assertSessionHasNoErrors();
        $this->patch($url, ['item' => $item['id'], 'stage' => $paint['id'], 'value' => null])->assertSessionHasNoErrors();
        $this->approvePendingSubmissions();
        $this->get($summary)->assertInertia(fn (Assert $page) => $page->where('report.actual', 0)->where('report.measured', 1)->where('report.expected', 4));
        $this->patch($url, ['item' => $item['id'], 'stage' => $prep['id'], 'value' => 100])->assertSessionHasNoErrors();
        $this->approvePendingSubmissions();
        $this->assertDatabaseCount('measurements', 1);
        $this->get($summary)->assertInertia(fn (Assert $page) => $page->where('report.actual', 6)->where('period.partial', true)->where('period.deviation', -14));
        $this->patch($url, ['close' => true])->assertSessionHasNoErrors();
        $this->patch($url, ['target' => 75])->assertSessionHasErrors('period');
        $publishedGroup = $group;
        $b = $this->vessel('Ferry', $a);
        $this->get(route('workspace', ['section' => 'builder', 'project' => $b]))->assertInertia(fn (Assert $page) => $page->where('draft.0.stages.0.name', 'Persiapan')->where('report.measured', 0));
        $group['stages'] = [$this->row('Pengujian mesin', 100)];
        $this->put(route('projects.formBuilder.update', $b), ['groups' => [$group], 'publish' => true])->assertSessionHasNoErrors();
        $this->get(route('dashboard', ['project' => $b]))->assertInertia(fn (Assert $page) => $page->where('report.groups.0.stages.0.name', 'Pengujian mesin'));
        $this->patch(route('projects.update', [$b, $p]), ['target' => 1])->assertNotFound();
        $this->put($structure, ['groups' => [$publishedGroup], 'publish' => true])->assertSessionHasNoErrors();
        $this->post(route('projects.period', $a), ['start' => '2026-01-08', 'end' => '2026-01-14'])->assertSessionHasNoErrors();
        $this->get($summary)->assertInertia(fn (Assert $page) => $page->where('period.revision', 1)->where('report.actual', 6)->where('history.1.revision', 2)->where('history.1.actual', null));
        $this->get(route('workspace', ['section' => 'input', 'project' => $a]))->assertInertia(fn (Assert $page) => $page
            ->where('report.groups.0.items.0.previous_progress', 60)
            ->where('report.groups.0.items.0.previous.'.$prep['id'].'.value', 100)
            ->where('report.groups.0.items.0.previous.'.$prep['id'].'.period_id', $p));
        $this->actingAs(User::factory()->create());
        $this->get($summary)->assertNotFound();
        $this->put($structure, ['groups' => []])->assertNotFound();
        $this->patch($url, ['target' => 1])->assertNotFound();
        $this->post(route('projects.store'), ['code' => 'X', 'name' => 'X', 'owner' => 'X', 'yard' => 'X', 'start' => $week['start'], 'end' => $week['end'], 'source' => $a])->assertNotFound();
    }

    public function test_period_labels_are_editable_and_fall_back_to_the_end_date_in_chart_history(): void
    {
        $this->actingAs(User::factory()->create());
        $project = $this->vessel('Tug');
        $group = [
            'id' => (string) Str::uuid(),
            'name' => 'Pengecatan',
            'items' => [$this->row('Lambung', 100)],
            'stages' => [$this->row('Persiapan', 100)],
        ];
        $this->put(route('projects.formBuilder.update', $project), ['groups' => [$group], 'publish' => true])->assertSessionHasNoErrors();
        $create = route('projects.period', $project);
        $this->post($create, ['start' => '2026-01-01', 'end' => '2026-01-07', 'target' => 20, 'label' => ' Minggu 1 '])
            ->assertSessionHasNoErrors();
        $period = DB::table('report_periods')->where('end', '2026-01-07')->value('id');
        $this->post($create, ['start' => '2026-01-08', 'end' => '2026-01-14'])->assertSessionHasNoErrors();

        $summary = route('dashboard', ['project' => $project, 'period' => $period]);
        $this->get($summary)->assertInertia(fn (Assert $page) => $page
            ->where('period.label', 'Minggu 1')
            ->where('history.0.axis_label', 'Minggu 1')
            ->where('history.1.axis_label', '2026-01-14'));

        $update = route('projects.update', [$project, $period]);
        $this->patch($update, ['label' => 'Pekan 1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('report_periods', ['id' => $period, 'label' => 'Pekan 1', 'target' => 20]);
        $this->get($summary)->assertInertia(fn (Assert $page) => $page->where('history.0.axis_label', 'Pekan 1'));

        $this->patch($update, ['label' => '   ', 'target' => 25])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('report_periods', ['id' => $period, 'label' => null, 'target' => 25]);
        $this->get($summary)->assertInertia(fn (Assert $page) => $page->where('history.0.axis_label', '2026-01-07'));

        $this->patch($update, ['label' => str_repeat('A', 41), 'target' => 30])->assertSessionHasErrors('label');
        $this->assertDatabaseHas('report_periods', ['id' => $period, 'label' => null, 'target' => 25]);
        $this->patch($update, ['close' => true])->assertSessionHasNoErrors();
        $this->patch($update, ['label' => 'Minggu 1'])->assertSessionHasErrors('period');
    }

    public function test_progress_plan_is_previewed_and_then_saved_as_report_periods(): void
    {
        $this->actingAs(User::factory()->create());
        $project = $this->vessel('Rencana');
        $baseline = DB::table('baselines')->insertGetId(['project_id' => $project, 'revision' => 1, 'structure' => '[]']);
        $input = ['start' => '2026-01-05', 'interval' => 'W', 'periods' => 5];

        $this->postJson(route('projects.periodPlan.preview', $project), $input)
            ->assertOk()
            ->assertJsonCount(5, 'rows')
            ->assertJsonPath('rows.1.target', 35.2);
        $this->assertDatabaseEmpty('report_periods');

        $this->post(route('projects.periodPlan.store', $project), $input)
            ->assertSessionHasNoErrors()
            ->assertRedirectToRoute('workspace', ['section' => 'rencana', 'project' => $project]);

        $this->assertDatabaseCount('report_periods', 5);
        $this->assertDatabaseHas('report_periods', ['baseline_id' => $baseline, 'start' => '2026-01-12', 'end' => '2026-01-18', 'label' => 'Minggu 2', 'target' => 35.2]);
        $this->assertDatabaseHas('report_periods', ['baseline_id' => $baseline, 'start' => '2026-02-02', 'end' => '2026-02-08', 'label' => 'Minggu 5', 'target' => 100]);
    }

    public function test_progress_plan_requires_a_baseline_and_a_project_without_periods(): void
    {
        $this->actingAs(User::factory()->create());
        $project = $this->vessel('Rencana');
        $store = route('projects.periodPlan.store', $project);
        $input = ['start' => '2026-03-01', 'interval' => 'M', 'periods' => 3];

        $this->post($store, $input)->assertSessionHasErrors(['start' => 'Terbitkan Form Builder terlebih dahulu.']);
        $this->assertDatabaseEmpty('report_periods');

        DB::table('baselines')->insert(['project_id' => $project, 'revision' => 1, 'structure' => '[]']);
        $this->post(route('projects.period', $project), ['start' => '2026-01-01', 'end' => '2026-01-07'])->assertSessionHasNoErrors();

        $this->post($store, $input)->assertSessionHasErrors(['start' => 'Rencana otomatis hanya tersedia jika proyek belum memiliki periode laporan.']);
        $this->assertDatabaseCount('report_periods', 1);
    }

    #[TestWith(['start', '01-01-2026'])]
    #[TestWith(['interval', 'D'])]
    #[TestWith(['periods', 0])]
    #[TestWith(['periods', 201])]
    #[TestWith(['alpha', 0])]
    #[TestWith(['beta', 51])]
    public function test_progress_plan_rejects_invalid_input(string $field, string|int $value): void
    {
        $this->actingAs(User::factory()->create());
        $project = $this->vessel('Rencana');
        $input = [$field => $value] + ['start' => '2026-01-01', 'interval' => 'W', 'periods' => 4];

        $this->postJson(route('projects.periodPlan.preview', $project), $input)->assertJsonValidationErrors($field);
        $this->post(route('projects.periodPlan.store', $project), $input)->assertSessionHasErrors($field);
    }

    #[TestWith(['projects.periodPlan.preview'])]
    #[TestWith(['projects.periodPlan.store'])]
    public function test_progress_plan_is_limited_to_the_project_owner(string $route): void
    {
        $this->actingAs(User::factory()->create());
        $project = $this->vessel('Rencana');

        $this->actingAs(User::factory()->create())
            ->post(route($route, $project), ['start' => '2026-01-01', 'interval' => 'W', 'periods' => 4])
            ->assertNotFound();
    }

    public function test_report_periods_can_be_rescheduled_reopened_and_deleted(): void
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);
        $project = $this->vessel('Tug');
        $item = $this->row('Lambung', 100);
        $stage = $this->row('Persiapan', 100);
        $group = ['id' => (string) Str::uuid(), 'name' => 'Pengecatan', 'items' => [$item], 'stages' => [$stage]];
        $this->put(route('projects.formBuilder.update', $project), ['groups' => [$group], 'publish' => true])->assertSessionHasNoErrors();
        $create = route('projects.period', $project);
        $this->post($create, ['start' => '2026-01-01', 'end' => '2026-01-07'])->assertSessionHasNoErrors();
        $created = $this->post($create, ['start' => '2026-01-08', 'end' => '2026-01-14'])->assertSessionHasNoErrors();
        $created->assertRedirectToRoute('workspace', ['section' => 'rencana', 'project' => $project, 'period' => DB::table('report_periods')->where('end', '2026-01-14')->value('id')]);
        $period = DB::table('report_periods')->where('end', '2026-01-07')->value('id');
        $update = route('projects.update', [$project, $period]);
        $destroy = route('projects.periods.destroy', [$project, $period]);

        $this->patch($update, ['start' => '2026-01-02', 'end' => '2026-01-06'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('report_periods', ['id' => $period, 'start' => '2026-01-02', 'end' => '2026-01-06']);
        $this->patch($update, ['end' => '2026-01-08'])->assertSessionHasErrors('start');
        $this->patch($update, ['end' => '2026-01-01'])->assertSessionHasErrors('end');
        $this->assertDatabaseHas('report_periods', ['id' => $period, 'start' => '2026-01-02', 'end' => '2026-01-06']);

        $this->patch($update, ['item' => $item['id'], 'stage' => $stage['id'], 'value' => 15])->assertSessionHasNoErrors();
        $this->approvePendingSubmissions();
        $this->get(route('workspace', ['section' => 'input', 'project' => $project]))->assertInertia(fn (Assert $page) => $page
            ->where('history.0.measurement_count', 1)
            ->where('history.1.measurement_count', 0));

        $this->get(route('workspace', ['section' => 'rencana', 'project' => $project]))
            ->assertInertia(fn (Assert $page) => $page->where('section', 'rencana')->has('history', 2));

        $this->patch($update, ['close' => true])->assertSessionHasNoErrors();
        $this->delete($destroy)->assertSessionHasErrors('period');
        $this->assertDatabaseHas('report_periods', ['id' => $period]);
        $this->patch($update, ['reopen' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('report_periods', ['id' => $period, 'closed_at' => null]);

        $this->actingAs(User::factory()->create())->delete($destroy)->assertNotFound();
        $this->actingAs($owner)->delete($destroy)
            ->assertRedirectToRoute('workspace', ['section' => 'rencana', 'project' => $project]);
        $this->assertDatabaseMissing('report_periods', ['id' => $period]);
        $this->assertDatabaseMissing('measurements', ['period_id' => $period]);
        $this->assertDatabaseCount('report_periods', 1);
    }
}
