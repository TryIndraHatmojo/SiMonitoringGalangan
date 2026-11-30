<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Planned S-curve whose cumulative targets follow the Beta cumulative distribution function. */
class ProgressPlan
{
    public const array RULES = [
        'start' => 'required|date_format:Y-m-d',
        'interval' => 'required|in:W,M',
        'periods' => 'required|integer|between:1,200',
        'alpha' => 'nullable|numeric|between:0.1,50',
        'beta' => 'nullable|numeric|between:0.1,50',
    ];

    private const float DEFAULT_SHAPE = 2.0;

    /**
     * @param  array{start: string, interval: string, periods: int|string, alpha?: float|int|string|null, beta?: float|int|string|null}  $input  Data validated with self::RULES.
     * @return list<array{start: string, end: string, label: string, period: float, target: float}>
     */
    public static function schedule(array $input): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $input['start'], 'UTC');
        $count = (int) $input['periods'];
        $weekly = $input['interval'] === 'W';
        $alpha = (float) ($input['alpha'] ?? self::DEFAULT_SHAPE);
        $beta = (float) ($input['beta'] ?? self::DEFAULT_SHAPE);
        // Each boundary is counted from the start date, so short months do not shift later periods.
        $boundary = fn (int $index): CarbonImmutable => $weekly ? $start->addWeeks($index) : $start->addMonthsNoOverflow($index);
        $totalDays = $start->diffInDays($boundary($count));

        $rows = [];
        $previous = 0.0;
        for ($number = 1; $number <= $count; $number++) {
            $next = $boundary($number);
            $target = $number === $count
                ? 100.0
                : round(self::betaCdf($start->diffInDays($next) / $totalDays, $alpha, $beta) * 100, 2);
            $rows[] = [
                'start' => $boundary($number - 1)->toDateString(),
                'end' => $next->subDay()->toDateString(),
                'label' => ($weekly ? 'Minggu ' : 'Bulan ').$number,
                'period' => round($target - $previous, 2),
                'target' => $target,
            ];
            $previous = $target;
        }

        return $rows;
    }

    /** Regularized incomplete beta function I_x(a, b). */
    public static function betaCdf(float $x, float $a, float $b): float
    {
        if ($x <= 0) {
            return 0.0;
        }
        if ($x >= 1) {
            return 1.0;
        }

        $front = exp(self::logGamma($a + $b) - self::logGamma($a) - self::logGamma($b) + $a * log($x) + $b * log(1 - $x));

        // The continued fraction converges quickly only below this point; above it, use the symmetry relation.
        return $x < ($a + 1) / ($a + $b + 2)
            ? $front * self::betaContinuedFraction($x, $a, $b) / $a
            : 1 - $front * self::betaContinuedFraction(1 - $x, $b, $a) / $b;
    }

    /** Lanczos approximation of ln Γ(x) for positive x. */
    private static function logGamma(float $x): float
    {
        if ($x < 0.5) {
            return log(M_PI / sin(M_PI * $x)) - self::logGamma(1 - $x);
        }

        $x -= 1;
        $sum = 0.99999999999980993;
        foreach ([
            676.5203681218851, -1259.1392167224028, 771.32342877765313, -176.61502916214059,
            12.507343278686905, -0.13857109526572012, 9.9843695780195716e-6, 1.5056327351493116e-7,
        ] as $index => $coefficient) {
            $sum += $coefficient / ($x + $index + 1);
        }
        $t = $x + 7.5;

        return 0.5 * log(2 * M_PI) + ($x + 0.5) * log($t) - $t + log($sum);
    }

    /** Continued fraction of the incomplete beta function, evaluated with the modified Lentz method. */
    private static function betaContinuedFraction(float $x, float $a, float $b): float
    {
        $nonZero = fn (float $value): float => abs($value) < 1e-30 ? 1e-30 : $value;
        $c = 1.0;
        $d = 1 / $nonZero(1 - ($a + $b) * $x / ($a + 1));
        $result = $d;
        for ($m = 1; $m <= 300; $m++) {
            $terms = [
                $m * ($b - $m) * $x / (($a + 2 * $m - 1) * ($a + 2 * $m)),
                -($a + $m) * ($a + $b + $m) * $x / (($a + 2 * $m) * ($a + 2 * $m + 1)),
            ];
            foreach ($terms as $term) {
                $d = 1 / $nonZero(1 + $term * $d);
                $c = $nonZero(1 + $term / $c);
                $delta = $d * $c;
                $result *= $delta;
            }
            if (abs($delta - 1) < 1e-12) {
                break;
            }
        }

        return $result;
    }
}
