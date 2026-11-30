import { percent } from '@/types/monitoring';

const width = 640;
const height = 224;
const left = 44;
const right = width - 16;
const bottom = 180;

type PlanPoint = { start: string; end: string; label: string; target: number };

/** Single-series preview of a planned S-curve, starting from 0% before the first period. */
export function PlanCurve({ rows }: { rows: PlanPoint[] }) {
    const step = (right - left) / rows.length;
    const x = (number: number) => left + step * number;
    const y = (value: number) => bottom - 1.6 * value;
    const labelEvery = Math.ceil(rows.length / 12);
    const points = [0, ...rows.map((row) => row.target)]
        .map((target, number) => `${x(number)},${y(target)}`)
        .join(' ');

    return (
        <figure className="min-w-0 rounded-lg bg-progress-surface p-3 text-progress-foreground">
            <figcaption className="text-sm font-medium">
                Kurva S rencana (kumulatif)
            </figcaption>
            <svg
                role="img"
                aria-label="Kurva S rencana kumulatif. Rincian tersedia dalam tabel di bawah grafik."
                viewBox={`0 0 ${width} ${height}`}
                className="w-full"
            >
                {[0, 25, 50, 75, 100].map((value) => (
                    <g key={value}>
                        <text
                            x={left - 8}
                            y={y(value) + 4}
                            fill="currentColor"
                            fontSize="11"
                            textAnchor="end"
                        >
                            {value}%
                        </text>
                        <line
                            x1={left}
                            x2={right}
                            y1={y(value)}
                            y2={y(value)}
                            stroke="var(--progress-grid)"
                        />
                    </g>
                ))}
                <polyline
                    points={points}
                    fill="none"
                    stroke="var(--progress-plan)"
                    strokeWidth="2"
                    strokeLinejoin="round"
                />
                {rows.map((row, index) => (
                    <g key={row.start}>
                        {rows.length <= 40 && (
                            <circle
                                cx={x(index + 1)}
                                cy={y(row.target)}
                                r="4"
                                fill="var(--progress-plan)"
                            />
                        )}
                        {index % labelEvery === 0 && (
                            <text
                                x={x(index + 1)}
                                y={bottom + 18}
                                fill="currentColor"
                                fontSize="11"
                                textAnchor="middle"
                            >
                                {index + 1}
                            </text>
                        )}
                        <rect
                            x={x(index + 0.5)}
                            y={y(100)}
                            width={step}
                            height={bottom - y(100)}
                            fill="transparent"
                        >
                            <title>
                                {`${row.label} (${row.start} s.d. ${row.end}) · Rencana ${percent(row.target)}`}
                            </title>
                        </rect>
                    </g>
                ))}
                <text
                    x={(left + right) / 2}
                    y={height - 6}
                    fill="currentColor"
                    fontSize="11"
                    textAnchor="middle"
                >
                    Periode ke-
                </text>
            </svg>
        </figure>
    );
}
