<?php

namespace Tests\Unit;

use App\Support\ProgressPlan;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class ProgressPlanTest extends TestCase
{
    #[TestWith([0.0, 2, 2, 0.0])]
    #[TestWith([1.0, 2, 2, 1.0])]
    #[TestWith([0.25, 2, 2, 0.15625])]
    #[TestWith([0.7, 1, 1, 0.7])]
    #[TestWith([0.3, 2, 5, 0.579825])]
    #[TestWith([0.8, 5, 2, 0.65536])]
    #[TestWith([0.25, 0.5, 0.5, 0.3333333333])]
    public function test_beta_cdf_matches_known_values(float $x, float $a, float $b, float $expected): void
    {
        $this->assertEqualsWithDelta($expected, ProgressPlan::betaCdf($x, $a, $b), 1e-9);
    }

    public function test_weekly_plan_accumulates_to_one_hundred_percent_over_consecutive_weeks(): void
    {
        $rows = ProgressPlan::schedule(['start' => '2026-01-05', 'interval' => 'W', 'periods' => 5]);

        $this->assertSame([10.4, 35.2, 64.8, 89.6, 100.0], array_column($rows, 'target'));
        $this->assertSame([10.4, 24.8, 29.6, 24.8, 10.4], array_column($rows, 'period'));
        $this->assertSame(['2026-01-05', '2026-01-12', '2026-01-19', '2026-01-26', '2026-02-02'], array_column($rows, 'start'));
        $this->assertSame(['2026-01-11', '2026-01-18', '2026-01-25', '2026-02-01', '2026-02-08'], array_column($rows, 'end'));
        $this->assertSame('Minggu 5', $rows[4]['label']);
    }

    public function test_monthly_plan_counts_each_boundary_from_the_start_date(): void
    {
        $rows = ProgressPlan::schedule(['start' => '2026-01-31', 'interval' => 'M', 'periods' => 3]);

        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], array_column($rows, 'start'));
        $this->assertSame(['2026-02-27', '2026-03-30', '2026-04-29'], array_column($rows, 'end'));
        $this->assertSame('Bulan 3', $rows[2]['label']);
    }

    public function test_shape_parameters_move_the_curve(): void
    {
        $rows = ProgressPlan::schedule(['start' => '2026-01-05', 'interval' => 'W', 'periods' => 2, 'alpha' => '2', 'beta' => '5']);

        $this->assertSame([89.06, 100.0], array_column($rows, 'target'));
    }
}
