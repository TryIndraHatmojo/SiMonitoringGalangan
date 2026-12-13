<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\WorkBreakdown;
use Database\Seeders\FerryRoRo1500GtDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FerryRoRo1500GtDemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_can_be_seeded_twice_with_the_workbook_weights_and_monthly_progress(): void
    {
        $owner = User::factory()->create();
        config(['monitoring.demo_owner_email' => $owner->email]);

        $this->seed([FerryRoRo1500GtDemoSeeder::class, FerryRoRo1500GtDemoSeeder::class]);

        $this->assertDatabaseCount('projects', 1);
        $this->assertDatabaseCount('baselines', 1);
        $this->assertDatabaseCount('report_periods', 19);
        $this->assertDatabaseCount('measurements', 0);
        $this->assertDatabaseHas('projects', ['code' => 'B.167.01.25', 'owner' => 'PT Sadena Mitra Bahari', 'is_demo' => true]);
        $october = DB::table('report_periods')->where('label', 'Oct 2026')->sole();
        $this->assertEquals(30.693, $october->target);
        $this->assertEquals(50.065, $october->reported_actual);
        $this->assertNotNull($october->closed_at);
        $this->assertNull(DB::table('report_periods')->where('label', 'Nov 2026')->value('reported_actual'));
    }

    public function test_baseline_weights_add_up_and_stages_follow_the_ferry_workbook(): void
    {
        $owner = User::factory()->create();
        config(['monitoring.demo_owner_email' => $owner->email]);
        $this->seed(FerryRoRo1500GtDemoSeeder::class);

        $groups = json_decode(DB::table('baselines')->value('structure'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertCount(25, $groups);
        $projectWeight = 0.0;
        foreach ($groups as $group) {
            $projectWeight += WorkBreakdown::isConstruction($group)
                ? $group['project_weight']
                : array_sum(array_column($group['items'], 'weight'));
            $this->assertEqualsWithDelta(100, array_sum(array_column(WorkBreakdown::leafStages($group), 'weight')), 0.0000001, $group['name']);
        }
        $this->assertEqualsWithDelta(100, $projectWeight, 0.0000001);

        $material = array_find($groups, fn (array $group): bool => $group['name'] === 'Material Konstruksi');
        $this->assertEqualsWithDelta(39.805, array_sum(array_column($material['items'], 'weight')), 0.0000001);
        $this->assertSame([80, 10, 10], array_column($material['stages'], 'weight'));

        $hull = array_find($groups, fn (array $group): bool => WorkBreakdown::isConstruction($group));
        $this->assertEqualsWithDelta(8.55, $hull['project_weight'], 0.0000001);
        $this->assertEqualsWithDelta(1324, array_sum(array_column($hull['items'], 'weight_tons')), 0.0001);
        $this->assertEqualsWithDelta(100, array_sum(array_column($hull['items'], 'group_weight')), 0.0000001);
        $fitUp = array_find(WorkBreakdown::leafStages($hull), fn (array $leaf): bool => $leaf['parent_name'] === 'Assembly' && $leaf['name'] === 'Fit-up');
        $this->assertEqualsWithDelta(18, $fitUp['weight'], 0.0000001);
        $this->assertSame(40.0, $fitUp['local_weight']);
    }
}
