<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BaselineRevisionTest extends TestCase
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
            'code' => 'TUG-1', 'name' => 'Tug', 'owner' => 'PT Owner', 'yard' => 'Galangan',
            'start' => '2026-01-01', 'end' => '2026-12-31',
        ])->assertSessionHasNoErrors();
        $this->project = DB::table('projects')->value('id');
        $this->group = [
            'id' => (string) Str::uuid(), 'name' => 'Painting',
            'items' => [$this->row('Lambung', 60), $this->row('Dek', 40)],
            'stages' => [$this->row('Persiapan', 50), $this->row('Pengecatan', 50)],
        ];
        $this->publish($this->group)->assertSessionHasNoErrors();
    }

    public function test_publishing_cannot_remove_a_measured_item(): void
    {
        $this->measure($this->period(1), 1, 50);
        $group = $this->group;
        $group['items'] = [[...$group['items'][0], 'weight' => 100]];

        $this->publish($group)->assertSessionHasErrors(['groups' => 'Item Dek sudah punya realisasi. Tandai dibatalkan, jangan dihapus.']);

        $this->assertDatabaseCount('baselines', 1);
    }

    public function test_publishing_cannot_remove_a_measured_stage(): void
    {
        $this->measure($this->period(1), 1, 50);
        $group = $this->group;
        $group['stages'] = [[...$group['stages'][1], 'weight' => 100]];

        $this->publish($group)->assertSessionHasErrors(['groups' => 'Tahap Persiapan sudah punya realisasi dan tidak bisa dihapus atau dijadikan kelompok tahap. Ubah bobotnya menjadi 0%.']);

        $this->assertDatabaseCount('baselines', 1);
    }

    public function test_a_cancelled_item_has_no_weight_and_leaves_earlier_periods_unchanged(): void
    {
        $measured = $this->period(1);
        $this->measure($measured, 1, 50);
        $later = $this->period(2);

        $this->publish($this->withDeckCancelled())->assertSessionHasNoErrors();

        $this->assertSame(0, $this->latestStructure()[0]['items'][1]['weight']);
        $this->get(route('dashboard', ['project' => $this->project, 'period' => $measured]))
            ->assertInertia(fn (Assert $page) => $page->where('period.revision', 1)->where('report.actual', 10));
        $this->measure($later, 0, 50);
        $this->get(route('dashboard', ['project' => $this->project, 'period' => $later]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('period.revision', 2)
                ->where('report.actual', 25)
                ->where('report.expected', 2));
    }

    public function test_a_cancelled_item_rejects_new_realization(): void
    {
        $this->publish($this->withDeckCancelled())->assertSessionHasNoErrors();
        $period = $this->period(1);

        $this->measure($period, 1, 50)->assertSessionHasErrors('item');

        $this->assertDatabaseEmpty('measurements');
    }

    public function test_a_group_needs_one_active_item(): void
    {
        $group = $this->withDeckCancelled();
        $group['items'][0]['cancelled'] = true;

        $this->publish($group)->assertSessionHasErrors(['groups' => 'Kelompok Painting harus punya minimal satu item aktif.']);
    }

    public function test_a_stored_cost_of_a_cancelled_item_blocks_publishing(): void
    {
        $group = $this->withDeckCancelled();
        $items = array_column($group['items'], 'id');
        $this->publishWithCosts($this->group, $items)->assertSessionHasNoErrors();
        $stored = DB::table('engineering_estimates')->where('revision', 0)->value('id');
        $lines = DB::table('engineering_estimate_lines')->where('engineering_estimate_id', $stored)->orderBy('position')->pluck('id')->all();

        $this->publishWithCosts($group, $items, $lines)->assertSessionHasErrors('estimate');

        $this->assertDatabaseCount('baselines', 2);
    }

    public function test_costs_weigh_only_active_items(): void
    {
        $group = $this->withDeckCancelled();

        $this->publishWithCosts($group, [$group['items'][0]['id']])->assertSessionHasNoErrors();

        $this->assertEquals([100, 0], array_column($this->latestStructure()[0]['items'], 'weight'));
    }

    public function test_a_cancelled_block_leaves_its_tonnage_out_of_the_weights(): void
    {
        $construction = [
            'id' => (string) Str::uuid(), 'name' => 'Konstruksi', 'type' => 'construction', 'manual_project_weight' => 100,
            'items' => [
                ['id' => (string) Str::uuid(), 'name' => '101', 'weight_tons' => '10'],
                ['id' => (string) Str::uuid(), 'name' => '102', 'weight_tons' => '30', 'cancelled' => true],
            ],
            'stages' => [$this->row('Erection', 100)],
        ];

        $this->put(route('projects.formBuilder.update', $this->project), ['groups' => [$construction], 'publish' => true])
            ->assertSessionHasNoErrors();

        $this->assertEquals([100, 0], array_column($this->latestStructure()[0]['items'], 'weight'));
    }

    public function test_only_empty_periods_after_the_last_filled_one_move_to_the_new_revision(): void
    {
        $closed = $this->period(1);
        $this->patch(route('projects.update', [$this->project, $closed]), ['close' => true]);
        $partial = $this->period(2);
        $this->measure($partial, 0, 50);
        $empty = [$this->period(3), $this->period(4)];
        $before = $this->reportOf($closed);

        $this->publish($this->group)->assertSessionHasNoErrors();

        $this->assertSame([1, 1, 2, 2], $this->revisions([$closed, $partial, ...$empty]));
        $this->assertSame($before, $this->reportOf($closed));
    }

    #[TestWith(['measurement'])]
    #[TestWith(['closed'])]
    #[TestWith(['aggregate'])]
    public function test_an_empty_period_before_a_filled_one_stays_on_its_revision(string $filledBy): void
    {
        $periods = [$this->period(1), $this->period(2), $this->period(3)];
        match ($filledBy) {
            'measurement' => $this->measure($periods[1], 0, 50),
            'closed' => $this->patch(route('projects.update', [$this->project, $periods[1]]), ['close' => true]),
            'aggregate' => DB::table('report_periods')->where('id', $periods[1])->update(['reported_actual' => 10]),
        };

        $this->publish($this->group)->assertSessionHasNoErrors();

        $this->assertSame([1, 1, 2], $this->revisions($periods));
    }

    public function test_every_period_moves_when_none_holds_data(): void
    {
        $periods = [$this->period(1), $this->period(2)];

        $this->publish($this->group)->assertSessionHasNoErrors();

        $this->assertSame([2, 2], $this->revisions($periods));
    }

    /** @return array<string, mixed> */
    private function row(string $name, int $weight): array
    {
        return ['id' => (string) Str::uuid(), 'name' => $name, 'weight' => $weight];
    }

    /** @return array<string, mixed> */
    private function withDeckCancelled(): array
    {
        $group = $this->group;
        $group['items'][0]['weight'] = 100;
        $group['items'][1]['cancelled'] = true;
        unset($group['items'][1]['weight']);

        return $group;
    }

    /** @param array<string, mixed> $group */
    private function publish(array $group): TestResponse
    {
        return $this->put(route('projects.formBuilder.update', $this->project), ['groups' => [$group], 'publish' => true]);
    }

    /**
     * @param  array<string, mixed>  $group
     * @param  list<string>  $items
     * @param  list<int>  $lines  ids of the stored draft lines being kept
     */
    private function publishWithCosts(array $group, array $items, array $lines = []): TestResponse
    {
        return $this->put(route('projects.formBuilder.update', $this->project), [
            'groups' => [$group],
            'publish' => true,
            'estimate' => [
                'exchange_rate_is_assumption' => true,
                'lines' => array_map(fn (string $item, int $index): array => [
                    'id' => $lines[$index] ?? null, 'description' => 'Cat', 'local_price_idr' => '100',
                    'local_price_is_lump_sum' => true, 'wbs_item_id' => $item,
                ], $items, array_keys($items)),
            ],
        ]);
    }

    private function period(int $week): int
    {
        $start = now()->setDate(2026, 1, 1)->addWeeks($week - 1);
        $this->post(route('projects.period', $this->project), [
            'start' => $start->toDateString(), 'end' => $start->copy()->addDays(6)->toDateString(),
        ])->assertSessionHasNoErrors();

        return DB::table('report_periods')->max('id');
    }

    private function measure(int $period, int $item, int $value): TestResponse
    {
        $response = $this->patch(route('projects.update', [$this->project, $period]), [
            'item' => $this->group['items'][$item]['id'],
            'stage' => $this->group['stages'][0]['id'],
            'value' => $value,
        ]);
        $this->approvePendingSubmissions();

        return $response;
    }

    /**
     * @param  list<int>  $periods
     * @return list<int>
     */
    private function revisions(array $periods): array
    {
        return array_map(fn (int $period): int => (int) DB::table('report_periods as p')
            ->join('baselines as b', 'b.id', '=', 'p.baseline_id')
            ->where('p.id', $period)
            ->value('b.revision'), $periods);
    }

    /** @return array<string, mixed> */
    private function reportOf(int $period): array
    {
        $report = [];
        $this->get(route('dashboard', ['project' => $this->project, 'period' => $period]))
            ->assertInertia(function (Assert $page) use (&$report): void {
                $report = $page->toArray()['props']['report'];
            });

        return $report;
    }

    /** @return list<array<string, mixed>> */
    private function latestStructure(): array
    {
        return json_decode(DB::table('baselines')->orderByDesc('revision')->value('structure'), true, flags: JSON_THROW_ON_ERROR);
    }
}
