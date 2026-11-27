import {
    Maximize,
    Minimize,
    Scan,
    Shrink,
    ZoomIn,
    ZoomOut,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { KeyboardEvent, PointerEvent as ReactPointerEvent } from 'react';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { Point, SideView } from '@/types/monitoring';

/** Screen position of the drawing: image pixel × scale + offset. */
type Camera = { scale: number; x: number; y: number };
type Size = { width: number; height: number };

type Gesture = {
    pointerId: number;
    kind: 'pan' | 'point' | 'shape';
    startX: number;
    startY: number;
    lastX: number;
    lastY: number;
    moved: boolean;
    recorded: boolean;
    index: number;
    points: Point[];
    area: string | null;
    button: number;
};

/** Pointer travel, in screen pixels, that turns a click into a drag. */
const DRAG_THRESHOLD = 4;
const DOUBLE_CLICK_MS = 350;

function clampPoint(x: number, y: number): Point {
    const clamp = (value: number) =>
        Number(Math.min(1, Math.max(0, value)).toFixed(6));

    return [clamp(x), clamp(y)];
}

function fitScale(image: SideView, size: Size) {
    return Math.min(size.width / image.width, size.height / image.height);
}

function limitScale(scale: number, image: SideView, size: Size) {
    const fit = fitScale(image, size);

    return Math.min(Math.max(scale, fit * 0.5), Math.max(fit * 40, 8));
}

/** Camera that shows the given area, or the whole drawing without one. */
function cameraFor(image: SideView, size: Size, points?: Point[]): Camera {
    const xs = points?.length ? points.map(([x]) => x) : [0, 1];
    const ys = points?.length ? points.map(([, y]) => y) : [0, 1];
    const left = Math.min(...xs) * image.width;
    const top = Math.min(...ys) * image.height;
    const width = Math.max(...xs) * image.width - left;
    const height = Math.max(...ys) * image.height - top;
    const padding = points?.length ? 0.7 : 0.97;
    const scale = limitScale(
        padding *
            Math.min(
                size.width / Math.max(width, 1),
                size.height / Math.max(height, 1),
            ),
        image,
        size,
    );

    return {
        scale,
        x: size.width / 2 - (left + width / 2) * scale,
        y: size.height / 2 - (top + height / 2) * scale,
    };
}

function zoomedAt(
    camera: Camera,
    factor: number,
    x: number,
    y: number,
    image: SideView,
    size: Size,
): Camera {
    const scale = limitScale(camera.scale * factor, image, size);
    const ratio = scale / camera.scale;

    return {
        scale,
        x: x - (x - camera.x) * ratio,
        y: y - (y - camera.y) * ratio,
    };
}

export function BlockMapCanvas({
    image,
    areas,
    active,
    selected,
    focus,
    fullscreen,
    onToggleFullscreen,
    onSelect,
    onPick,
    onRecord,
    onChange,
    onRemove,
    onCloseShape,
    onUndo,
    onRedo,
}: {
    image: SideView;
    areas: { id: string; name: string; points: Point[] }[];
    active: { points: Point[]; drawing: boolean; name: string } | null;
    selected: number | null;
    /** A new `request` number moves the view to `points`. */
    focus: { request: number; points?: Point[] };
    fullscreen: boolean;
    onToggleFullscreen: () => void;
    onSelect: (index: number | null) => void;
    onPick: (id: string) => void;
    /** Remember the current shape for undo, before a change. */
    onRecord: () => void;
    onChange: (update: (points: Point[]) => Point[]) => void;
    onRemove: (index: number) => void;
    onCloseShape: () => void;
    onUndo: () => void;
    onRedo: () => void;
}) {
    const frame = useRef<HTMLDivElement>(null);
    const svg = useRef<SVGSVGElement>(null);
    const gesture = useRef<Gesture | null>(null);
    const lastTap = useRef({ index: -1, time: 0 });
    const [view, setView] = useState<{
        size: Size | null;
        camera: Camera;
        request: number;
    }>({
        size: null,
        camera: { scale: 1, x: 0, y: 0 },
        request: focus.request,
    });
    const { size, camera } = view;

    if (size && view.request !== focus.request) {
        setView({
            size,
            camera: focus.points
                ? cameraFor(image, size, focus.points)
                : camera,
            request: focus.request,
        });
    }

    // Only the first measurement frames the requested area; later resizes keep the center.
    const initialPoints = useRef(focus.points);

    useEffect(() => {
        const element = frame.current;

        if (!element) {
            return;
        }

        const observer = new ResizeObserver(([entry]) => {
            const next = {
                width: entry.contentRect.width,
                height: entry.contentRect.height,
            };

            if (!next.width || !next.height) {
                return;
            }

            setView((current) => ({
                ...current,
                size: next,
                camera: current.size
                    ? {
                          ...current.camera,
                          x:
                              current.camera.x +
                              (next.width - current.size.width) / 2,
                          y:
                              current.camera.y +
                              (next.height - current.size.height) / 2,
                      }
                    : cameraFor(image, next, initialPoints.current),
            }));
        });
        observer.observe(element);

        return () => observer.disconnect();
    }, [image]);

    function setCamera(update: (camera: Camera, size: Size) => Camera) {
        setView((current) =>
            current.size
                ? { ...current, camera: update(current.camera, current.size) }
                : current,
        );
    }

    // React registers wheel listeners as passive, which cannot stop page scrolling.
    useEffect(() => {
        const element = svg.current;

        if (!element) {
            return;
        }

        function zoom(event: WheelEvent) {
            event.preventDefault();
            const box = (
                event.currentTarget as Element
            ).getBoundingClientRect();
            const delta = event.deltaY * (event.deltaMode === 1 ? 16 : 1);
            const factor = Math.exp(-delta * (event.ctrlKey ? 0.01 : 0.0015));

            setView((current) =>
                current.size
                    ? {
                          ...current,
                          camera: zoomedAt(
                              current.camera,
                              factor,
                              event.clientX - box.left,
                              event.clientY - box.top,
                              image,
                              current.size,
                          ),
                      }
                    : current,
            );
        }

        element.addEventListener('wheel', zoom, { passive: false });

        return () => element.removeEventListener('wheel', zoom);
    }, [image]);

    function zoomBy(factor: number) {
        setCamera((current, size) =>
            zoomedAt(
                current,
                factor,
                size.width / 2,
                size.height / 2,
                image,
                size,
            ),
        );
    }

    function show(points?: Point[]) {
        setCamera((_, size) => cameraFor(image, size, points));
    }

    function imagePoint(clientX: number, clientY: number): Point {
        const box = svg.current!.getBoundingClientRect();

        return clampPoint(
            (clientX - box.left - camera.x) / camera.scale / image.width,
            (clientY - box.top - camera.y) / camera.scale / image.height,
        );
    }

    function startGesture(event: ReactPointerEvent<SVGSVGElement>) {
        // 0 is the main button, 1 the wheel button, which always pans.
        if (gesture.current || event.button > 1) {
            return;
        }

        event.preventDefault();
        frame.current?.focus({ preventScroll: true });
        event.currentTarget.setPointerCapture(event.pointerId);

        const target = (event.target as Element).closest<SVGElement>(
            '[data-role]',
        );
        const role = event.button === 0 ? target?.dataset.role : undefined;
        const next: Gesture = {
            pointerId: event.pointerId,
            kind: 'pan',
            startX: event.clientX,
            startY: event.clientY,
            lastX: event.clientX,
            lastY: event.clientY,
            moved: false,
            recorded: false,
            index: Number(target?.dataset.index ?? -1),
            points: active?.points ?? [],
            area: target?.dataset.area ?? null,
            button: event.button,
        };

        if (role === 'point') {
            next.kind = 'point';
            onSelect(next.index);
        } else if (role === 'middle') {
            // Insert a point on this edge and drag it straight away.
            const at = next.index + 1;
            const point = imagePoint(event.clientX, event.clientY);
            onRecord();
            onChange((points) => [
                ...points.slice(0, at),
                point,
                ...points.slice(at),
            ]);
            onSelect(at);
            next.kind = 'point';
            next.index = at;
            next.recorded = true;
        } else if (role === 'shape') {
            next.kind = 'shape';
        }

        gesture.current = next;
    }

    function moveGesture(event: ReactPointerEvent<SVGSVGElement>) {
        const current = gesture.current;

        if (!current || current.pointerId !== event.pointerId) {
            return;
        }

        const stepX = event.clientX - current.lastX;
        const stepY = event.clientY - current.lastY;
        current.lastX = event.clientX;
        current.lastY = event.clientY;

        if (
            !current.moved &&
            Math.hypot(
                event.clientX - current.startX,
                event.clientY - current.startY,
            ) < DRAG_THRESHOLD
        ) {
            return;
        }

        const firstMove = !current.moved;
        current.moved = true;

        if (current.kind === 'pan') {
            // Include the travel swallowed while this could still be a click.
            const x = firstMove ? event.clientX - current.startX : stepX;
            const y = firstMove ? event.clientY - current.startY : stepY;
            setCamera((camera) => ({
                ...camera,
                x: camera.x + x,
                y: camera.y + y,
            }));

            return;
        }

        if (!current.recorded) {
            current.recorded = true;
            onRecord();
        }

        if (current.kind === 'point') {
            const point = imagePoint(event.clientX, event.clientY);
            const index = current.index;
            onChange((points) =>
                points.map((existing, i) => (i === index ? point : existing)),
            );

            return;
        }

        // Move the whole shape without letting any point leave the drawing.
        const xs = current.points.map(([x]) => x);
        const ys = current.points.map(([, y]) => y);
        const shift = (value: number, values: number[]) =>
            Math.min(
                1 - Math.max(...values),
                Math.max(-Math.min(...values), value),
            );
        const x = shift(
            (event.clientX - current.startX) / camera.scale / image.width,
            xs,
        );
        const y = shift(
            (event.clientY - current.startY) / camera.scale / image.height,
            ys,
        );
        const start = current.points;
        onChange(() => start.map(([px, py]) => clampPoint(px + x, py + y)));
    }

    function endGesture(event: ReactPointerEvent<SVGSVGElement>) {
        const current = gesture.current;

        if (!current || current.pointerId !== event.pointerId) {
            return;
        }

        gesture.current = null;

        if (
            current.moved ||
            current.button !== 0 ||
            event.type !== 'pointerup'
        ) {
            return;
        }

        if (current.kind === 'point') {
            // A click on an edge handle only inserts the point.
            if (current.recorded) {
                return;
            }

            const now = event.timeStamp;
            const double =
                lastTap.current.index === current.index &&
                now - lastTap.current.time < DOUBLE_CLICK_MS;
            lastTap.current = { index: current.index, time: now };

            if (double) {
                lastTap.current = { index: -1, time: 0 };
                onRemove(current.index);
            } else if (
                active?.drawing &&
                current.index === 0 &&
                active.points.length >= 3
            ) {
                onCloseShape();
            }
        } else if (active?.drawing) {
            const point = imagePoint(event.clientX, event.clientY);
            onRecord();
            onChange((points) => [...points, point]);
            onSelect(active.points.length);
        } else if (current.kind === 'pan') {
            if (current.area) {
                onPick(current.area);
            } else {
                onSelect(null);
            }
        }
    }

    function handleKey(event: KeyboardEvent<HTMLDivElement>) {
        if (event.target !== event.currentTarget) {
            return;
        }

        const key = event.key.toLowerCase();
        const command = event.ctrlKey || event.metaKey;
        const arrows: Record<string, [number, number]> = {
            arrowleft: [-1, 0],
            arrowright: [1, 0],
            arrowup: [0, -1],
            arrowdown: [0, 1],
        };

        if (command && key === 'z' && !event.shiftKey) {
            onUndo();
        } else if (command && (key === 'y' || key === 'z')) {
            onRedo();
        } else if (command) {
            return;
        } else if (key === 'delete' || key === 'backspace') {
            if (selected !== null) {
                onRemove(selected);
            }
        } else if (arrows[key]) {
            const [x, y] = arrows[key];
            const step = event.shiftKey ? 10 : 1;

            if (selected !== null && active?.points[selected]) {
                if (!event.repeat) {
                    onRecord();
                }

                onChange((points) =>
                    points.map(([px, py], i) =>
                        i === selected
                            ? clampPoint(
                                  px + (x * step) / camera.scale / image.width,
                                  py + (y * step) / camera.scale / image.height,
                              )
                            : [px, py],
                    ),
                );
            } else {
                setCamera((current) => ({
                    ...current,
                    x: current.x - x * step * 20,
                    y: current.y - y * step * 20,
                }));
            }
        } else if (key === '+' || key === '=') {
            zoomBy(1.25);
        } else if (key === '-') {
            zoomBy(0.8);
        } else if (key === '0') {
            show();
        } else if (key === 'escape') {
            if (selected !== null) {
                onSelect(null);
            } else if (fullscreen) {
                onToggleFullscreen();
            }
        } else {
            return;
        }

        event.preventDefault();
    }

    // Handles and labels keep the same size on screen at every zoom level.
    const px = (value: number) => value / camera.scale;
    const toImage = ([x, y]: Point): Point => [
        x * image.width,
        y * image.height,
    ];
    const path = (points: Point[]) => points.map(toImage).join(' ');

    function label(points: Point[], name: string) {
        const [x, y] = toImage([
            points.reduce((sum, [x]) => sum + x, 0) / points.length,
            points.reduce((sum, [, y]) => sum + y, 0) / points.length,
        ]);

        return (
            <text
                x={x}
                y={y}
                fontSize={px(12)}
                strokeWidth={px(3)}
                textAnchor="middle"
                dominantBaseline="middle"
                className="pointer-events-none fill-neutral-900 stroke-white font-semibold [paint-order:stroke]"
            >
                {name}
            </text>
        );
    }

    return (
        <div className={cn('flex min-w-0 flex-col', fullscreen && 'flex-1')}>
            <div className="mb-2 flex flex-wrap items-center gap-2">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => zoomBy(0.8)}
                >
                    <ZoomOut aria-hidden="true" /> Perkecil
                </Button>
                <span className="w-14 text-center text-sm tabular-nums">
                    {size
                        ? Math.round(
                              (camera.scale / fitScale(image, size)) * 100,
                          )
                        : 100}
                    %
                </span>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => zoomBy(1.25)}
                >
                    <ZoomIn aria-hidden="true" /> Perbesar
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => show()}
                >
                    <Shrink aria-hidden="true" /> Pas layar
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={!active?.points.length}
                    onClick={() => show(active?.points)}
                >
                    <Scan aria-hidden="true" /> Fokus area
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="ml-auto"
                    aria-pressed={fullscreen}
                    onClick={onToggleFullscreen}
                >
                    {fullscreen ? (
                        <Minimize aria-hidden="true" />
                    ) : (
                        <Maximize aria-hidden="true" />
                    )}
                    {fullscreen ? 'Keluar layar penuh' : 'Layar penuh'}
                </Button>
            </div>
            <div
                ref={frame}
                tabIndex={0}
                role="application"
                aria-label="Kanvas pemetaan blok. Gunakan tombol plus, minus, dan panah untuk navigasi."
                onKeyDown={handleKey}
                className={cn(
                    'relative overflow-hidden rounded-md border bg-neutral-200 outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    fullscreen ? 'min-h-64 flex-1' : 'h-[60vh] min-h-80',
                )}
            >
                <svg
                    ref={svg}
                    className={cn(
                        'absolute inset-0 size-full touch-none select-none',
                        active?.drawing
                            ? 'cursor-crosshair'
                            : 'cursor-grab active:cursor-grabbing',
                    )}
                    onPointerDown={startGesture}
                    onPointerMove={moveGesture}
                    onPointerUp={endGesture}
                    onPointerCancel={endGesture}
                    onContextMenu={(event) => {
                        event.preventDefault();
                        const target = (
                            event.target as Element
                        ).closest<SVGElement>('[data-role="point"]');

                        if (target) {
                            onRemove(Number(target.dataset.index));
                        }
                    }}
                >
                    <g
                        transform={`translate(${camera.x} ${camera.y}) scale(${camera.scale})`}
                        visibility={size ? 'visible' : 'hidden'}
                    >
                        <rect
                            width={image.width}
                            height={image.height}
                            className="fill-white"
                        />
                        <image
                            href={image.url}
                            width={image.width}
                            height={image.height}
                        />
                        {areas.map((area) => (
                            <g
                                key={area.id}
                                data-role="area"
                                data-area={area.id}
                            >
                                <polygon
                                    points={path(area.points)}
                                    className={cn(
                                        'fill-sky-500/25 stroke-sky-700',
                                        !active?.drawing &&
                                            'cursor-pointer hover:fill-sky-500/45',
                                    )}
                                    strokeWidth={1.5}
                                    vectorEffect="non-scaling-stroke"
                                >
                                    <title>{area.name}</title>
                                </polygon>
                                {label(area.points, area.name)}
                            </g>
                        ))}
                        {active && (
                            <>
                                {active.drawing ? (
                                    <polyline
                                        points={path(active.points)}
                                        className="fill-fuchsia-500/20 stroke-fuchsia-700"
                                        strokeWidth={2}
                                        vectorEffect="non-scaling-stroke"
                                    />
                                ) : (
                                    <polygon
                                        data-role="shape"
                                        points={path(active.points)}
                                        className="cursor-move fill-fuchsia-500/25 stroke-fuchsia-700"
                                        strokeWidth={2}
                                        vectorEffect="non-scaling-stroke"
                                    />
                                )}
                                {active.points.length > 0 &&
                                    active.name &&
                                    label(active.points, active.name)}
                                {!active.drawing &&
                                    active.points.map((point, index) => {
                                        const next =
                                            active.points[
                                                (index + 1) %
                                                    active.points.length
                                            ];
                                        const [x, y] = toImage([
                                            (point[0] + next[0]) / 2,
                                            (point[1] + next[1]) / 2,
                                        ]);

                                        return (
                                            <g
                                                key={index}
                                                data-role="middle"
                                                data-index={index}
                                                className="cursor-copy"
                                            >
                                                <circle
                                                    cx={x}
                                                    cy={y}
                                                    r={px(9)}
                                                    fill="transparent"
                                                />
                                                <circle
                                                    cx={x}
                                                    cy={y}
                                                    r={px(5)}
                                                    className="fill-white/90 stroke-fuchsia-700"
                                                    strokeWidth={1}
                                                    vectorEffect="non-scaling-stroke"
                                                />
                                                <path
                                                    d={`M ${x - px(3)} ${y} h ${px(6)} M ${x} ${y - px(3)} v ${px(6)}`}
                                                    className="stroke-fuchsia-700"
                                                    strokeWidth={1.5}
                                                    vectorEffect="non-scaling-stroke"
                                                />
                                            </g>
                                        );
                                    })}
                                {active.points.map((point, index) => {
                                    const [x, y] = toImage(point);

                                    return (
                                        <g
                                            key={index}
                                            data-role="point"
                                            data-index={index}
                                            className="cursor-move"
                                        >
                                            <circle
                                                cx={x}
                                                cy={y}
                                                r={px(12)}
                                                fill="transparent"
                                            />
                                            <circle
                                                cx={x}
                                                cy={y}
                                                r={px(
                                                    selected === index ? 7 : 5,
                                                )}
                                                className={
                                                    selected === index
                                                        ? 'fill-fuchsia-700 stroke-white'
                                                        : 'fill-white stroke-fuchsia-700'
                                                }
                                                strokeWidth={2}
                                                vectorEffect="non-scaling-stroke"
                                            />
                                        </g>
                                    );
                                })}
                            </>
                        )}
                    </g>
                </svg>
            </div>
        </div>
    );
}
