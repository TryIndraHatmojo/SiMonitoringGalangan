import { useCallback, useState } from 'react';
import { CartesianGrid, Line, LineChart, XAxis, YAxis } from 'recharts';
import { ChartContainer, ChartTooltip } from '@/components/ui/chart';
import { percent } from '@/types/monitoring';

export type SCurvePoint = {
    key: string | number;
    start: string;
    end: string;
    label: string;
    target: number | null;
    actual?: number | null;
    deviation?: number | null;
    /** Zero point before the first period: drawn, but without a tick or tooltip. */
    isOrigin?: boolean;
    partial?: boolean;
    isSimulated?: boolean;
    isProjectSummary?: boolean;
    revision?: number;
    measurementCount?: number;
    closed?: boolean;
};

type Datum = SCurvePoint & { time: number };
type Series = 'target' | 'actual';

const series = {
    target: { label: 'Rencana', color: 'var(--progress-plan)' },
    actual: { label: 'Realisasi', color: 'var(--progress-actual)' },
};

const axisTick = { fill: 'var(--progress-foreground)', fontSize: 12 };
const maxTickLength = 14;
const maxPeriodsWithDots = 40;

const shorten = (label: string) => {
    const characters = Array.from(label);

    return characters.length > maxTickLength
        ? `${characters.slice(0, maxTickLength - 1).join('')}…`
        : label;
};

/** Shared plan/realisation S-curve on a date axis, with one tooltip per period. */
export function SCurveChart({
    points,
    title,
}: {
    points: SCurvePoint[];
    title: string;
}) {
    // While the chart scrolls sideways, the tooltip is pinned inside the visible part.
    const [scrolledTo, setScrolledTo] = useState<number>();
    const trackScroll = useCallback((region: HTMLDivElement) => {
        const update = () =>
            setScrolledTo(
                region.scrollWidth > region.clientWidth
                    ? region.scrollLeft
                    : undefined,
            );
        const observer = new ResizeObserver(update);

        observer.observe(region);
        region.addEventListener('scroll', update, { passive: true });

        return () => {
            observer.disconnect();
            region.removeEventListener('scroll', update);
        };
    }, []);
    const data: Datum[] = points.map((point) => ({
        ...point,
        time: Date.parse(point.isOrigin ? point.start : point.end),
    }));
    const periods = data.filter((datum) => !datum.isOrigin);
    const labels = new Map(
        periods.map((datum) => [datum.time, shorten(datum.label)]),
    );
    const longestTick = Math.max(
        0,
        ...Array.from(labels.values(), (label) => Array.from(label).length),
    );
    const axisHeight = Math.ceil(longestTick * 4.2) + 24;
    const keys: Series[] = data.some((datum) => datum.actual != null)
        ? ['target', 'actual']
        : ['target'];
    const lastIndex = (key: Series) =>
        data.findLastIndex((datum) => datum[key] != null);

    /** Keeps the two end labels apart when both lines end near each other. */
    const labelBelow = (key: Series, datum: Datum) => {
        const other = datum[key === 'target' ? 'actual' : 'target'];
        const value = Number(datum[key]);

        return (
            other != null &&
            value >= 8 &&
            (value < other || (value === other && key === 'actual'))
        );
    };

    const dot =
        (key: Series) =>
        ({ cx, cy, index }: { cx?: number; cy?: number; index?: number }) => {
            const datum = data[index ?? -1];

            if (
                !datum ||
                datum.isOrigin ||
                datum[key] == null ||
                cx == null ||
                cy == null
            ) {
                return <g key={`${key}-${index}`} />;
            }

            const isLast = index === lastIndex(key);
            const startsRight = datum.time === periods[0]?.time;

            return (
                <g key={`${key}-${index}`}>
                    {periods.length <= maxPeriodsWithDots && (
                        <circle
                            cx={cx}
                            cy={cy}
                            r={4}
                            strokeWidth={2}
                            stroke={series[key].color}
                            fill={
                                key === 'actual' && datum.partial
                                    ? 'var(--progress-surface)'
                                    : series[key].color
                            }
                        />
                    )}
                    {isLast && (
                        <text
                            x={cx}
                            y={labelBelow(key, datum) ? cy + 20 : cy - 10}
                            textAnchor={startsRight ? 'start' : 'end'}
                            fontSize={12}
                            fontWeight={600}
                            fill="var(--progress-foreground)"
                            stroke="var(--progress-surface)"
                            strokeWidth={4}
                            paintOrder="stroke"
                        >
                            {series[key].label} {percent(datum[key])}
                        </text>
                    )}
                </g>
            );
        };

    return (
        <div
            ref={trackScroll}
            className="overflow-x-auto"
            role="region"
            aria-label={`Grafik ${title}`}
            tabIndex={0}
        >
            <div style={{ minWidth: periods.length * 44 }}>
                <ChartContainer
                    config={series}
                    className="aspect-auto h-80 w-full [&_.recharts-curve.recharts-tooltip-cursor]:stroke-progress-foreground [&_.recharts-surface:focus-visible]:outline-2 [&_.recharts-surface:focus-visible]:outline-progress-foreground [&_.recharts-surface:focus-visible]:outline-solid"
                >
                    <LineChart
                        data={data}
                        title={title}
                        desc="Persentase kumulatif per periode. Gunakan tombol panah untuk membaca tiap periode."
                        margin={{ top: 24, right: 16, bottom: 0, left: 0 }}
                    >
                        <CartesianGrid
                            vertical={false}
                            stroke="var(--progress-grid)"
                        />
                        <XAxis
                            dataKey="time"
                            type="number"
                            scale="time"
                            domain={['dataMin', 'dataMax']}
                            ticks={periods.map((datum) => datum.time)}
                            tickFormatter={(time: number) =>
                                labels.get(time) ?? ''
                            }
                            interval="preserveStartEnd"
                            minTickGap={4}
                            tick={axisTick}
                            angle={-35}
                            textAnchor="end"
                            height={axisHeight}
                            // Room for the first rotated label, which grows leftwards.
                            padding={{ left: 40, right: 8 }}
                            stroke="var(--progress-grid)"
                        />
                        <YAxis
                            domain={[0, 100]}
                            ticks={[0, 25, 50, 75, 100]}
                            tickFormatter={(value: number) => `${value}%`}
                            width={44}
                            tick={axisTick}
                            axisLine={false}
                            tickLine={false}
                        />
                        <ChartTooltip
                            isAnimationActive={false}
                            position={
                                scrolledTo === undefined
                                    ? undefined
                                    : { x: scrolledTo + 48, y: 0 }
                            }
                            content={({ active, payload }) => {
                                const datum = payload?.[0]?.payload as
                                    | Datum
                                    | undefined;

                                return active && datum && !datum.isOrigin ? (
                                    <PeriodTooltip datum={datum} />
                                ) : null;
                            }}
                        />
                        {keys.map((key) => (
                            <Line
                                key={key}
                                dataKey={key}
                                name={series[key].label}
                                type="linear"
                                stroke={series[key].color}
                                strokeWidth={2}
                                strokeDasharray={
                                    key === 'target' ? '6 4' : undefined
                                }
                                dot={dot(key)}
                                activeDot={{ r: 6 }}
                                isAnimationActive={false}
                            />
                        ))}
                    </LineChart>
                </ChartContainer>
            </div>
        </div>
    );
}

function PeriodTooltip({ datum }: { datum: Datum }) {
    const values = [
        ['Rencana', percent(datum.target)],
        ...(datum.actual !== undefined
            ? [
                  ['Realisasi', percent(datum.actual)],
                  [
                      'Deviasi',
                      (Number(datum.deviation) > 0 ? '+' : '') +
                          percent(datum.deviation, ' poin %'),
                  ],
              ]
            : []),
    ];
    const notes = [
        datum.partial && datum.actual != null && 'Realisasi masih parsial',
        datum.isSimulated && 'Data simulasi',
        datum.isProjectSummary && 'Dari ringkasan proyek',
        datum.revision !== undefined && `Baseline revisi ${datum.revision}`,
        !!datum.measurementCount && `${datum.measurementCount} pengukuran`,
        datum.closed !== undefined &&
            (datum.closed ? 'Periode ditutup' : 'Periode masih terbuka'),
    ].filter((note) => typeof note === 'string');

    return (
        <div className="grid max-w-64 gap-2 rounded-md border bg-popover p-3 text-xs text-popover-foreground shadow-md">
            <div>
                {datum.label !== datum.end && (
                    <p className="font-semibold break-words">{datum.label}</p>
                )}
                <p className="tabular-nums">
                    {datum.start} s.d. {datum.end}
                </p>
            </div>
            <dl className="grid grid-cols-[auto_auto] justify-between gap-x-4 gap-y-1">
                {values.map(([name, value]) => (
                    <div key={name} className="contents">
                        <dt>{name}</dt>
                        <dd className="text-right font-medium tabular-nums">
                            {value}
                        </dd>
                    </div>
                ))}
            </dl>
            {notes.length > 0 && (
                <ul className="border-t pt-2 text-muted-foreground">
                    {notes.map((note) => (
                        <li key={note}>{note}</li>
                    ))}
                </ul>
            )}
        </div>
    );
}
