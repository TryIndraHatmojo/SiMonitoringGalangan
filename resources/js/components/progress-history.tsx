import { SCurveChart, type SCurvePoint } from '@/components/s-curve-chart';
import { percent, type Period } from '@/types/monitoring';

export function History({ history }: { history: Period[] }) {
    const points: SCurvePoint[] = history.map((period) => ({
        key: period.id,
        start: period.start,
        end: period.end,
        label: period.axis_label,
        target: period.target == null ? null : Number(period.target),
        actual: period.actual,
        deviation: period.deviation,
        partial: period.partial,
        isSimulated: period.is_simulated,
        isProjectSummary: period.reported_actual != null,
        revision: period.revision,
        measurementCount: period.measurement_count,
        closed: period.closed_at != null,
    }));

    return (
        <section className="min-w-0 border-progress-grid bg-progress-surface text-progress-foreground">
            <h2>Kurva S pembangunan</h2>
            {!history.length ? (
                <span>Belum ada periode laporan.</span>
            ) : (
                <>
                    <div className="flex flex-wrap gap-5 text-sm">
                        <span className="text-progress-actual">
                            ● Realisasi
                        </span>
                        <span className="text-progress-plan">┄ Rencana</span>
                        {history.some(
                            (p) => p.partial && p.actual !== null,
                        ) && <span>○ Parsial</span>}
                    </div>
                    <SCurveChart points={points} title="Kurva S pembangunan" />
                    <details>
                        <summary className="cursor-pointer">
                            Rincian historis
                        </summary>
                        <table className="[&_td]:border-progress-grid [&_th]:border-progress-grid [&_th]:text-current">
                            <thead>
                                <tr>
                                    <th>Akhir periode</th>
                                    <th>Rencana</th>
                                    <th>Realisasi</th>
                                    <th>Deviasi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {history.map((p) => (
                                    <tr key={p.id}>
                                        <td>{p.end}</td>
                                        <td>{percent(p.target)}</td>
                                        <td>
                                            {percent(p.actual)}{' '}
                                            {p.is_simulated ? '(simulasi)' : ''}
                                            {p.reported_actual != null
                                                ? '(ringkasan proyek)'
                                                : ''}
                                            {p.partial && p.actual != null
                                                ? '(parsial)'
                                                : ''}
                                        </td>
                                        <td>
                                            {percent(p.deviation, ' poin %')}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </details>
                </>
            )}
        </section>
    );
}
