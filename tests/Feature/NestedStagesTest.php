<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\WorkBreakdown;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NestedStagesTest extends TestCase
{
    use RefreshDatabase;

    private int $project;

    /** @var array<string, mixed> */
    private array $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
        $this->post(route('projects.store'), [
            'code' => 'FRY-1', 'name' => 'Ferry', 'owner' => 'PT Owner', 'yard' => 'Galangan',
            'start' => '2026-01-01', 'end' => '2026-12-31',
        ])->assertSessionHasNoErrors();
        $this->project = DB::table('projects')->value('id');
        $this->group = [
            'id' => (string) Str::uuid(), 'name' => 'Konstruksi Ferry',
            'items' => [$this->row('Blok A', 100)],
            'stages' => [
                $this->parent('Fabrication', 35, [['Marking', 40], ['Cutting', 55], ['Inspection', 5]]),
                $this->parent('Assembly', 45, [['Fit-up', 40], ['Welding', 55], ['Inspection', 5]]),
                $this->row('Erection', 20),
            ],
        ];
    }

    public function test_sub_stages_publish_and_get_an_effective_weight_that_adds_up_to_the_group(): void
    {
        $this->publish($this->group)->assertSessionHasNoErrors();

        $leaves = WorkBreakdown::leafStages($this->storedGroup());
        $this->assertSame(['Marking', 'Cutting', 'Inspection', 'Fit-up', 'Welding', 'Inspection', 'Erection'], array_column($leaves, 'name'));
        $this->assertEqualsWithDelta(18, $leaves[3]['weight'], 0.000001);
        $this->assertSame('Assembly', $leaves[3]['parent_name']);
        $this->assertSame(40.0, $leaves[3]['local_weight']);
        $this->assertNull($leaves[6]['parent_id']);
        $this->assertEqualsWithDelta(100, array_sum(array_column($leaves, 'weight')), 0.000001);
    }

    public function test_effective_weights_of_uneven_sub_stages_add_up_to_the_parent_exactly(): void
    {
        $group = $this->group;
        $group['stages'] = [
            $this->parent('Perakitan', 10, [['A', 33.333334], ['B', 33.333333], ['C', 33.333333]]),
            $this->row('Sisa', 90),
        ];

        $leaves = WorkBreakdown::leafStages($group);

        $this->assertEqualsWithDelta(10, array_sum(array_column(array_slice($leaves, 0, 3), 'weight')), 0.0000001);
    }

    public function test_sub_stage_weights_must_total_100_percent(): void
    {
        $group = $this->group;
        $group['stages'][0]['children'][2]['weight'] = 4;

        $this->publish($group)->assertSessionHasErrors(['groups' => 'Total bobot sub-tahap Fabrication di kelompok Konstruksi Ferry harus 100%.']);

        $this->assertDatabaseCount('baselines', 0);
    }

    public function test_a_sub_stage_cannot_have_sub_stages_of_its_own(): void
    {
        $group = $this->group;
        $group['stages'][0]['children'][0]['children'] = [$this->row('Terlalu dalam', 100)];

        $this->publish($group)->assertSessionHasErrors();

        $this->assertDatabaseCount('baselines', 0);
    }

    public function test_an_empty_sub_stage_list_keeps_the_stage_as_a_leaf(): void
    {
        $group = $this->group;
        $group['stages'] = [[...$this->row('Satu tahap', 100), 'children' => []]];

        $this->publish($group)->assertSessionHasNoErrors();

        $this->assertArrayNotHasKey('children', $this->storedGroup()['stages'][0]);
    }

    public function test_realization_is_entered_on_sub_stages_only_and_weighted_by_the_effective_weight(): void
    {
        $this->publish($this->group)->assertSessionHasNoErrors();
        $period = $this->period();
        $assembly = $this->storedGroup()['stages'][1];
        $item = $this->storedGroup()['items'][0]['id'];

        $this->patch(route('projects.update', [$this->project, $period]), ['item' => $item, 'stage' => $assembly['id'], 'value' => 100])
            ->assertNotFound();

        $this->patch(route('projects.update', [$this->project, $period]), ['item' => $item, 'stage' => $assembly['children'][0]['id'], 'value' => 100])
            ->assertSessionHasNoErrors();
        $this->approvePendingSubmissions();

        $this->get(route('dashboard', ['project' => $this->project, 'period' => $period]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('report.groups.0.items.0.progress', fn ($progress) => abs($progress - 18) < 0.000001)
                ->where('report.expected', 7)
                ->where('report.measured', 1));
    }

    public function test_a_waiting_submission_names_the_sub_stage_with_its_parent(): void
    {
        $this->publish($this->group)->assertSessionHasNoErrors();
        $period = $this->period();
        $stored = $this->storedGroup();

        $this->patch(route('projects.update', [$this->project, $period]), [
            'item' => $stored['items'][0]['id'], 'stage' => $stored['stages'][1]['children'][1]['id'], 'value' => 50,
        ])->assertSessionHasNoErrors();

        $reviewer = User::factory()->admin()->create();
        DB::table('project_members')->insert(['project_id' => $this->project, 'user_id' => $reviewer->id]);
        $this->actingAs($reviewer)->get(route('workspace', ['section' => 'approval']))->assertInertia(fn (Assert $page) => $page
            ->where('approvals.0.stage_name', 'Assembly › Welding'));
    }

    public function test_a_measured_sub_stage_cannot_be_turned_into_a_stage_group(): void
    {
        $this->publish($this->group)->assertSessionHasNoErrors();
        $period = $this->period();
        $stored = $this->storedGroup();
        $this->patch(route('projects.update', [$this->project, $period]), [
            'item' => $stored['items'][0]['id'], 'stage' => $stored['stages'][2]['id'], 'value' => 50,
        ])->assertSessionHasNoErrors();
        $this->approvePendingSubmissions();

        $group = $stored;
        $group['stages'][2] = [...$group['stages'][2], 'children' => [$this->row('Fit-up', 100)]];

        $this->publish($group)->assertSessionHasErrors(['groups' => 'Tahap Erection sudah punya realisasi dan tidak bisa dihapus atau dijadikan kelompok tahap. Ubah bobotnya menjadi 0%.']);
    }

    /** @return array<string, mixed> */
    private function row(string $name, int|float $weight): array
    {
        return ['id' => (string) Str::uuid(), 'name' => $name, 'weight' => $weight];
    }

    /**
     * @param  list<array{0: string, 1: int|float}>  $children
     * @return array<string, mixed>
     */
    private function parent(string $name, int|float $weight, array $children): array
    {
        return $this->row($name, $weight) + ['children' => array_map(fn (array $child): array => $this->row(...$child), $children)];
    }

    /** @param  array<string, mixed>  $group */
    private function publish(array $group): TestResponse
    {
        return $this->put(route('projects.formBuilder.update', $this->project), ['groups' => [$group], 'publish' => true]);
    }

    /** @return array<string, mixed> */
    private function storedGroup(): array
    {
        $structure = DB::table('baselines')->where('project_id', $this->project)->orderByDesc('revision')->value('structure');

        return json_decode($structure, true, flags: JSON_THROW_ON_ERROR)[0];
    }

    private function period(): int
    {
        $this->post(route('projects.period', $this->project), ['start' => '2026-01-01', 'end' => '2026-01-07'])
            ->assertSessionHasNoErrors();

        return DB::table('report_periods')->max('id');
    }
}
