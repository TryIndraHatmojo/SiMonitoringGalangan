<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class FormBuilderSaveTest extends TestCase
{
    use RefreshDatabase;

    private const array TRIANGLE = [[0.1, 0.1], [0.4, 0.1], [0.4, 0.8]];

    private int $project;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->actingAs(User::factory()->create());
        $this->post(route('projects.store'), [
            'code' => 'FERRY-1500', 'name' => 'Ferry 1500 GT', 'owner' => 'PT Owner', 'yard' => 'Galangan',
            'start' => '2026-01-01', 'end' => '2026-12-31',
        ])->assertSessionHasNoErrors();
        $this->project = DB::table('projects')->value('id');
        $this->post(route('projects.sideView.store', $this->project), [
            'image' => UploadedFile::fake()->image('side-view.png', 2000, 320),
        ])->assertSessionHasNoErrors();
    }

    public function test_one_publish_saves_new_work_rows_costs_and_areas_into_a_baseline(): void
    {
        $group = $this->group();
        $block = $group['items'][0]['id'];

        $this->save($group, '250', [$block => self::TRIANGLE], publish: true)->assertSessionHasNoErrors();

        $this->assertSame([$group['id']], array_column($this->draft(), 'id'));
        $this->assertDatabaseHas('block_areas', ['project_id' => $this->project, 'item' => $block]);
        $this->assertDatabaseHas('baselines', ['project_id' => $this->project, 'revision' => 1]);
        $this->assertDatabaseHas('engineering_estimates', ['revision' => 1, 'bac_idr' => '250.00']);
        $this->get(route('workspace', ['section' => 'builder', 'project' => $this->project]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('estimate.equivalent_idr', '250.00')
                ->where('blockAreas.'.$block, self::TRIANGLE));
    }

    public function test_a_rejected_publish_keeps_the_previous_wbs_costs_and_areas(): void
    {
        $group = $this->group();
        $first = $group['items'][0]['id'];
        $this->save($group, '250', [$first => self::TRIANGLE])->assertSessionHasNoErrors();

        $changed = $group;
        $changed['name'] = 'Lambung';
        $changed['stages'][0]['weight'] = 50;

        $this->save($changed, '900', [], publish: true)->assertSessionHasErrors('groups');

        $this->assertSame('Konstruksi', $this->draft()[0]['name']);
        $this->assertDatabaseHas('engineering_estimate_lines', ['local_price_idr' => '250']);
        $this->assertDatabaseHas('block_areas', ['item' => $first]);
        $this->assertDatabaseCount('baselines', 0);
    }

    public function test_a_draft_keeps_the_stored_cost_of_a_removed_group(): void
    {
        $group = $this->group();
        $this->save($group, '250', [])->assertSessionHasNoErrors();
        $line = DB::table('engineering_estimate_lines')->value('id');

        $this->put(route('projects.formBuilder.update', $this->project), [
            'groups' => [],
            'estimate' => $this->estimate($group['id'], '250', $line),
        ])->assertSessionHasNoErrors();

        $this->assertSame([], $this->draft());
        $this->assertDatabaseHas('engineering_estimate_lines', ['wbs_group_id' => $group['id']]);
    }

    #[TestWith(['estimasi'])]
    #[TestWith(['peta'])]
    public function test_estimate_and_block_mapping_no_longer_have_their_own_menu(string $section): void
    {
        $this->get('/monitoring/'.$section)->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function group(): array
    {
        return [
            'id' => (string) Str::uuid(), 'name' => 'Konstruksi', 'type' => 'construction',
            'items' => [['id' => (string) Str::uuid(), 'name' => '101', 'weight_tons' => '10']],
            'stages' => [['id' => (string) Str::uuid(), 'name' => 'Erection', 'weight' => 100]],
        ];
    }

    /** @return array<string, mixed> */
    private function estimate(string $group, string $cost, ?int $line = null): array
    {
        return [
            'exchange_rate_is_assumption' => true,
            'lines' => [[
                'id' => $line, 'description' => 'Pelat baja', 'local_price_idr' => $cost,
                'local_price_is_lump_sum' => true, 'wbs_group_id' => $group,
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $group
     * @param  array<string, list<list<float>>>  $areas
     */
    private function save(array $group, string $cost, array $areas, bool $publish = false): TestResponse
    {
        return $this->put(route('projects.formBuilder.update', $this->project), [
            'groups' => [$group],
            'estimate' => $this->estimate($group['id'], $cost),
            'areas' => $areas,
            'publish' => $publish,
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function draft(): array
    {
        return json_decode(DB::table('projects')->where('id', $this->project)->value('draft'), true, flags: JSON_THROW_ON_ERROR);
    }
}
