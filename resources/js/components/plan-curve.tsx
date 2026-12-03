import { SCurveChart, type SCurvePoint } from '@/components/s-curve-chart';

type PlanPoint = { start: string; end: string; label: string; target: number };

/** Single-series preview of a planned S-curve, starting from 0% before the first period. */
export function PlanCurve({ rows }: { rows: PlanPoint[] }) {
    const points: SCurvePoint[] = rows.map((row) => ({
        ...row,
        key: row.start,
    }));
    const origin: SCurvePoint[] = rows.length
        ? [{ ...points[0], key: 'origin', target: 0, isOrigin: true }]
        : [];

    return (
        <figure className="min-w-0 rounded-lg border bg-progress-surface p-3 text-progress-foreground">
            <figcaption className="text-sm font-medium">
                Kurva S rencana (kumulatif)
            </figcaption>
            <SCurveChart
                points={[...origin, ...points]}
                title="Kurva S rencana kumulatif"
            />
        </figure>
    );
}
