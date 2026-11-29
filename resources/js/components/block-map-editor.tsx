import { Form, router } from '@inertiajs/react';
import { Redo2, Trash2, Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { BlockMapCanvas } from '@/components/block-map-canvas';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { destroy, store } from '@/routes/projects/sideView';
import type { BlockAreas, MapBlock, Point, SideView } from '@/types/monitoring';

type Shape = { points: Point[]; drawing: boolean };

type Editing = Shape & {
    previous: string | null;
    item: string;
    past: Shape[];
    future: Shape[];
};

function editingFor(block: string, areas: BlockAreas): Editing {
    const points = areas[block];

    return {
        previous: points ? block : null,
        item: block,
        points: points ?? [],
        drawing: !points,
        past: [],
        future: [],
    };
}

function shapeOf({ points, drawing }: Shape): Shape {
    return { points, drawing };
}

export function BlockMapEditor({
    project,
    sideView,
    blocks,
    areas,
    onChange,
    onImageDeleted,
    onPendingChange,
    requested,
}: {
    project: number;
    sideView: SideView | null;
    blocks: MapBlock[];
    areas: BlockAreas;
    onChange: (areas: BlockAreas) => void;
    onImageDeleted: () => void;
    /** Reports an area that is being edited but not applied yet. */
    onPendingChange: (pending: boolean) => void;
    /** A new `id` opens `block` for editing. */
    requested: { id: number; block: string | null };
}) {
    const [editing, setEditing] = useState<Editing | null>(() => {
        const block = blocks.find((block) => block.id === requested.block);

        return block ? editingFor(block.id, areas) : null;
    });
    const [handled, setHandled] = useState(requested.id);
    const [selected, setSelected] = useState<number | null>(null);
    const [focus, setFocus] = useState(() => ({
        request: 0,
        points: editing?.previous ? areas[editing.previous] : undefined,
    }));
    const [fullscreen, setFullscreen] = useState(false);
    const names = new Map(blocks.map((block) => [block.id, block.name]));
    const dirty =
        editing !== null &&
        (editing.past.length > 0 ||
            (editing.previous !== null && editing.item !== editing.previous));

    useEffect(() => onPendingChange(dirty), [dirty, onPendingChange]);

    // An area with unapplied changes stays open instead of being replaced.
    if (handled !== requested.id) {
        setHandled(requested.id);
        if (requested.block && !dirty) {
            const block = requested.block;
            setEditing(editingFor(block, areas));
            setSelected(null);
            setFocus((current) => ({
                request: current.request + 1,
                points: areas[block],
            }));
        }
    }

    /** Switch to another area, asking first when changes would be lost. */
    function open(next: Editing | null) {
        if (
            dirty &&
            !window.confirm(
                'Perubahan area belum disimpan. Buang perubahan tersebut?',
            )
        ) {
            return false;
        }

        setEditing(next);
        setSelected(null);

        return true;
    }

    function update(change: (current: Editing) => Editing) {
        setEditing((current) => current && change(current));
    }

    function record() {
        update((current) => ({
            ...current,
            past: [...current.past.slice(-99), shapeOf(current)],
            future: [],
        }));
    }

    function removePoint(index: number) {
        record();
        update((current) => {
            const points = current.points.filter((_, i) => i !== index);

            return {
                ...current,
                points,
                // Fewer than three points is no longer a shape, so keep drawing.
                drawing: current.drawing || points.length < 3,
            };
        });
        setSelected(null);
    }

    function undo() {
        update((current) => {
            const previous = current.past.at(-1);

            return previous
                ? {
                      ...current,
                      ...previous,
                      past: current.past.slice(0, -1),
                      future: [shapeOf(current), ...current.future],
                  }
                : current;
        });
        setSelected(null);
    }

    function redo() {
        update((current) => {
            const [next, ...future] = current.future;

            return next
                ? {
                      ...current,
                      ...next,
                      past: [...current.past, shapeOf(current)],
                      future,
                  }
                : current;
        });
        setSelected(null);
    }

    function apply() {
        if (!editing) {
            return;
        }

        if (
            editing.item !== editing.previous &&
            areas[editing.item] &&
            !window.confirm(
                `Blok ${names.get(editing.item)} sudah punya area. Ganti dengan area ini?`,
            )
        ) {
            return;
        }

        const next = { ...areas };
        if (editing.previous) {
            delete next[editing.previous];
        }
        next[editing.item] = editing.points;
        onChange(next);
        setEditing(null);
    }

    function removeArea(block: string) {
        const next = { ...areas };
        delete next[block];
        onChange(next);
        setEditing(null);
    }

    const upload = (
        <section>
            <h2>Gambar side view kapal</h2>
            <p>
                Unggah satu gambar side view penuh kapal. Format PNG, JPG, atau
                WEBP, maksimal 10 MB. Gambar langsung tersimpan saat diunggah
                atau dihapus.
            </p>
            <Form
                {...store.form(project)}
                className="flex flex-wrap items-end gap-3"
                options={{ preserveScroll: true }}
                resetOnSuccess
            >
                {({ errors, processing }) => (
                    <>
                        <label className="min-w-0 flex-1">
                            File gambar
                            <Input
                                name="image"
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                required
                            />
                        </label>
                        <Button disabled={processing}>
                            {sideView ? 'Ganti gambar' : 'Unggah gambar'}
                        </Button>
                        {sideView && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            'Hapus gambar side view beserta semua area blok?',
                                        )
                                    ) {
                                        router.delete(destroy.url(project), {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                setEditing(null);
                                                onImageDeleted();
                                            },
                                        });
                                    }
                                }}
                            >
                                Hapus gambar
                            </Button>
                        )}
                        <InputError
                            className="basis-full"
                            message={errors.image}
                        />
                        {sideView && (
                            <p className="basis-full">
                                Saat gambar diganti, area blok tetap disimpan.
                                Periksa kembali posisinya.
                            </p>
                        )}
                    </>
                )}
            </Form>
        </section>
    );

    if (!sideView) {
        return upload;
    }

    return (
        <>
            {upload}
            <section
                className={cn(
                    'flex min-w-0 flex-col',
                    fullscreen &&
                        'fixed inset-0 z-40 overflow-auto !rounded-none',
                )}
            >
                <h2>Petakan area blok</h2>
                {!blocks.length && (
                    <p>
                        Belum ada blok. Buat kelompok Konstruksi dan daftar blok
                        di tab Struktur Pekerjaan (WBS).
                    </p>
                )}
                <div className="mb-3 flex flex-wrap items-end gap-2">
                    {editing ? (
                        <>
                            <div className="grid w-full min-w-0 gap-1.5 sm:w-64">
                                <label htmlFor="area-block">
                                    Blok pada area ini
                                </label>
                                <Combobox
                                    id="area-block"
                                    label="Blok pada area ini"
                                    placeholder="Pilih blok"
                                    value={editing.item}
                                    onValueChange={(item) =>
                                        update((current) => ({
                                            ...current,
                                            item,
                                        }))
                                    }
                                    options={blocks.map((block) => ({
                                        value: block.id,
                                        label:
                                            block.name +
                                            (areas[block.id]
                                                ? ' (terpetakan)'
                                                : ''),
                                        group: block.group,
                                    }))}
                                />
                            </div>
                            <Button
                                disabled={
                                    !names.has(editing.item) ||
                                    editing.points.length < 3
                                }
                                onClick={apply}
                            >
                                Terapkan area
                            </Button>
                            {editing.drawing && (
                                <Button
                                    variant="secondary"
                                    disabled={editing.points.length < 3}
                                    onClick={() => {
                                        record();
                                        update((current) => ({
                                            ...current,
                                            drawing: false,
                                        }));
                                    }}
                                >
                                    Selesai menggambar
                                </Button>
                            )}
                            <Button
                                variant="outline"
                                disabled={!editing.past.length}
                                onClick={undo}
                            >
                                <Undo2 aria-hidden="true" /> Urungkan
                            </Button>
                            <Button
                                variant="outline"
                                disabled={!editing.future.length}
                                onClick={redo}
                            >
                                <Redo2 aria-hidden="true" /> Ulangi
                            </Button>
                            <Button
                                variant="outline"
                                disabled={selected === null}
                                onClick={() => {
                                    if (selected !== null) {
                                        removePoint(selected);
                                    }
                                }}
                            >
                                <Trash2 aria-hidden="true" /> Hapus titik
                            </Button>
                            <Button
                                variant="outline"
                                disabled={!editing.points.length}
                                onClick={() => {
                                    record();
                                    update((current) => ({
                                        ...current,
                                        points: [],
                                        drawing: true,
                                    }));
                                    setSelected(null);
                                }}
                            >
                                Gambar ulang
                            </Button>
                            {editing.previous && (
                                <Button
                                    variant="destructive"
                                    onClick={() => {
                                        if (
                                            editing.previous &&
                                            window.confirm(
                                                `Hapus area blok ${names.get(editing.previous)}?`,
                                            )
                                        ) {
                                            removeArea(editing.previous);
                                        }
                                    }}
                                >
                                    Hapus area
                                </Button>
                            )}
                            <Button variant="ghost" onClick={() => open(null)}>
                                Batal
                            </Button>
                        </>
                    ) : (
                        <Button
                            disabled={!blocks.length}
                            onClick={() =>
                                open({
                                    previous: null,
                                    item: '',
                                    points: [],
                                    drawing: true,
                                    past: [],
                                    future: [],
                                })
                            }
                        >
                            Gambar area baru
                        </Button>
                    )}
                </div>
                <BlockMapCanvas
                    key={sideView.url}
                    image={sideView}
                    areas={blocks
                        .filter(
                            (block) =>
                                areas[block.id] &&
                                block.id !== editing?.previous,
                        )
                        .map((block) => ({
                            id: block.id,
                            name: block.name,
                            points: areas[block.id],
                        }))}
                    active={
                        editing && {
                            points: editing.points,
                            drawing: editing.drawing,
                            name: names.get(editing.item) ?? '',
                        }
                    }
                    selected={selected}
                    focus={focus}
                    fullscreen={fullscreen}
                    onToggleFullscreen={() => setFullscreen((value) => !value)}
                    onSelect={setSelected}
                    onPick={(id) => open(editingFor(id, areas))}
                    onRecord={record}
                    onChange={(change) =>
                        update((current) => ({
                            ...current,
                            points: change(current.points),
                        }))
                    }
                    onRemove={removePoint}
                    onCloseShape={() => {
                        record();
                        update((current) => ({ ...current, drawing: false }));
                        setSelected(null);
                    }}
                    onUndo={undo}
                    onRedo={redo}
                />
                <p>
                    {editing?.drawing
                        ? 'Klik untuk menambah titik (minimal 3). Klik titik pertama atau “Selesai menggambar” untuk menutup bentuk.'
                        : editing
                          ? 'Seret titik untuk memindahkan, tanda + untuk menambah titik, atau isi area untuk memindahkan seluruhnya. Klik ganda, klik kanan, atau tombol Delete menghapus titik. Panah menggeser titik terpilih.'
                          : 'Klik area untuk mengubahnya, atau gambar area baru.'}{' '}
                    Roda mouse untuk zoom, seret gambar untuk berpindah.
                </p>
            </section>
            {blocks.length > 0 && (
                <section>
                    <h2>Daftar blok</h2>
                    <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        {blocks.map((block) => (
                            <li key={block.id}>
                                <button
                                    type="button"
                                    aria-pressed={editing?.item === block.id}
                                    className={`w-full rounded-md border p-3 text-left text-sm wrap-anywhere ${editing?.item === block.id ? 'bg-accent text-accent-foreground' : ''}`}
                                    onClick={() => {
                                        if (open(editingFor(block.id, areas))) {
                                            setFocus((current) => ({
                                                request: current.request + 1,
                                                points: areas[block.id],
                                            }));
                                        }
                                    }}
                                >
                                    <strong className="block">
                                        {block.name}
                                    </strong>
                                    {block.group} ·{' '}
                                    {areas[block.id]
                                        ? 'Terpetakan'
                                        : 'Belum dipetakan'}
                                </button>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
        </>
    );
}
