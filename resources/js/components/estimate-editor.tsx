import { useEffect, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { money } from '@/types/monitoring';
import type {
    EstimateDraft,
    EstimateInput,
    EstimateLineInput,
    Group,
} from '@/types/monitoring';

const LINE_FIELDS = [
    ['description', 'Uraian', 'text'],
    ['quantity', 'Volume', 'decimal'],
    ['unit', 'Satuan', 'text'],
    ['local_price_idr', 'Harga lokal (Rp)', 'decimal'],
    ['usd_unit_price', 'Harga satuan impor (USD)', 'decimal'],
] as const;

const PAGE_SIZE = 25;

export function draftInput(estimate: EstimateDraft | null): EstimateInput {
    return {
        exchange_rate_idr_per_usd: trimDecimal(
            estimate?.exchange_rate_idr_per_usd,
        ),
        exchange_rate_date: estimate?.exchange_rate_date ?? null,
        exchange_rate_is_assumption:
            estimate?.exchange_rate_is_assumption ?? true,
        lines: (estimate?.lines ?? []).map((row) => ({
            id: row.id,
            description: row.description,
            quantity: trimDecimal(row.quantity),
            unit: row.unit,
            local_price_idr: trimDecimal(row.local_price_idr),
            local_price_is_lump_sum: row.local_price_is_lump_sum,
            usd_unit_price: trimDecimal(row.usd_unit_price),
            wbs_item_id: row.wbs_item_id,
            wbs_group_id: row.wbs_group_id ?? null,
        })),
    };
}

function trimDecimal(value: string | null | undefined) {
    return value?.includes('.')
        ? value.replace(/0+$/, '').replace(/\.$/, '')
        : (value ?? null);
}

function mappingKey(line: EstimateLineInput) {
    if (line.wbs_group_id) {
        return 'group:' + line.wbs_group_id.toLowerCase();
    }

    return line.wbs_item_id ? 'item:' + line.wbs_item_id.toLowerCase() : '';
}

export function EstimateEditor({
    value,
    onChange,
    saved,
    changed,
    errors,
    onClearErrors,
    groups,
    onOpenWbs,
}: {
    value: EstimateInput;
    onChange: (value: EstimateInput) => void;
    saved: EstimateDraft | null;
    changed: boolean;
    errors: Partial<Record<string, string>>;
    onClearErrors: () => void;
    groups: Group[];
    onOpenWbs: () => void;
}) {
    const nextId = useRef(-1);
    const lineEditor = useRef<HTMLFieldSetElement>(null);
    const [editing, setEditing] = useState<number | null>(null);
    const [seenErrors, setSeenErrors] = useState(errors);
    // A rejected save opens the first line that needs fixing.
    if (errors !== seenErrors) {
        setSeenErrors(errors);
        const path = Object.keys(errors).find((key) =>
            /^estimate\.lines\.\d+\./.test(key),
        );
        const line = path ? value.lines[Number(path.split('.')[2])] : undefined;
        if (line) {
            setEditing(line.id);
        }
    }
    useEffect(() => {
        if (editing !== null) {
            lineEditor.current?.focus();
        }
    }, [editing]);
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('');
    const [page, setPage] = useState(0);
    const draftById = new Map(saved?.lines.map((line) => [line.id, line]));
    const targets = new Map<
        string,
        { name: string; group: Group; isGroup: boolean }
    >();
    for (const group of groups) {
        if (group.type === 'construction') {
            targets.set('group:' + group.id.toLowerCase(), {
                name: group.name || 'Kelompok baru',
                group,
                isGroup: true,
            });
        } else {
            for (const item of group.items.filter((row) => !row.cancelled)) {
                targets.set('item:' + item.id.toLowerCase(), {
                    name: item.name || 'Item baru',
                    group,
                    isGroup: false,
                });
            }
        }
    }
    const rows = value.lines
        .map((line, index) => ({
            line,
            index,
            mapping: targets.get(mappingKey(line)),
            source: draftById.get(line.id),
        }))
        .filter(
            ({ line, mapping }) =>
                (!filter || mapping?.group.id === filter) &&
                [line.description, mapping?.name].some((value) =>
                    value
                        ?.toLocaleLowerCase('id-ID')
                        .includes(search.trim().toLocaleLowerCase('id-ID')),
                ),
        );
    const lastPage = Math.max(0, Math.ceil(rows.length / PAGE_SIZE) - 1);
    const currentPage = Math.min(page, lastPage);
    const editingIndex = value.lines.findIndex(({ id }) => id === editing);
    const editingLine = value.lines[editingIndex];
    const editingTarget = editingLine ? mappingKey(editingLine) : '';

    function setField<Key extends keyof EstimateInput>(
        key: Key,
        field: EstimateInput[Key],
    ) {
        onChange({ ...value, [key]: field });
    }

    function changeLine(patch: Partial<EstimateLineInput>) {
        setField(
            'lines',
            value.lines.map((line) =>
                line.id === editing ? { ...line, ...patch } : line,
            ),
        );
    }

    function addLine() {
        const id = nextId.current--;
        setField('lines', [
            ...value.lines,
            {
                id,
                description: '',
                quantity: null,
                unit: null,
                local_price_idr: null,
                local_price_is_lump_sum: false,
                usd_unit_price: null,
                wbs_item_id: null,
                wbs_group_id: null,
            },
        ]);
        setEditing(id);
    }

    return (
        <div className="grid min-w-0 gap-4">
            <section>
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2>Kurs estimasi</h2>
                        <p>Anggaran dasar dihitung sebelum profit galangan.</p>
                    </div>
                </div>
                <div>
                    <div className="mt-3 grid gap-3 sm:grid-cols-2">
                        <label>
                            Kurs (Rp per USD)
                            <Input
                                inputMode="decimal"
                                value={value.exchange_rate_idr_per_usd ?? ''}
                                aria-invalid={
                                    !!errors[
                                        'estimate.exchange_rate_idr_per_usd'
                                    ]
                                }
                                onChange={(event) =>
                                    setField(
                                        'exchange_rate_idr_per_usd',
                                        event.target.value.replace(',', '.'),
                                    )
                                }
                            />
                            <InputError
                                message={
                                    errors['estimate.exchange_rate_idr_per_usd']
                                }
                            />
                        </label>
                        <label>
                            Tanggal kurs
                            <Input
                                type="date"
                                value={value.exchange_rate_date ?? ''}
                                onChange={(event) =>
                                    setField(
                                        'exchange_rate_date',
                                        event.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={errors['estimate.exchange_rate_date']}
                            />
                        </label>
                    </div>
                    <label className="mt-4 flex items-center gap-2">
                        <input
                            type="checkbox"
                            checked={value.exchange_rate_is_assumption}
                            onChange={(event) =>
                                setField(
                                    'exchange_rate_is_assumption',
                                    event.target.checked,
                                )
                            }
                        />
                        Kurs masih asumsi
                    </label>
                    <InputError
                        message={errors['estimate.exchange_rate_is_assumption']}
                    />
                </div>
                <div className="mt-4 grid gap-3 border-t pt-4 sm:grid-cols-3">
                    {[
                        ['Subtotal lokal', money(saved?.local_idr)],
                        ['Subtotal impor', money(saved?.import_usd, 'USD')],
                        [
                            'Ekuivalen rupiah (BAC)',
                            money(saved?.equivalent_idr),
                        ],
                    ].map(([label, value]) => (
                        <div key={label}>
                            <span className="text-sm text-muted-foreground">
                                {label}
                            </span>
                            <strong className="block text-lg tabular-nums">
                                {value}
                            </strong>
                        </div>
                    ))}
                </div>
                <div aria-live="polite">
                    {changed && (
                        <p>Jumlah diperbarui setelah draft disimpan.</p>
                    )}
                </div>
            </section>
            <section className="min-w-0">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <h2>Rincian biaya</h2>
                    <Button type="button" variant="outline" onClick={addLine}>
                        Tambah baris
                    </Button>
                </div>
                {groups.length === 0 && (
                    <p>
                        Buat struktur pekerjaan di{' '}
                        <button
                            type="button"
                            className="underline"
                            onClick={onOpenWbs}
                        >
                            Struktur Pekerjaan (WBS)
                        </button>{' '}
                        untuk memetakan biaya.
                    </p>
                )}
                <InputError message={errors['estimate.lines']} />
                {editingLine && (
                    <fieldset
                        ref={lineEditor}
                        tabIndex={-1}
                        className="my-4 rounded-lg border p-4"
                    >
                        <legend className="px-2 text-sm font-semibold">
                            Baris {editingIndex + 1}
                        </legend>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {LINE_FIELDS.map(([key, label, mode]) => {
                                const error =
                                    errors[
                                        `estimate.lines.${editingIndex}.${key}`
                                    ];
                                return (
                                    <label key={key}>
                                        {label}
                                        <Input
                                            inputMode={mode}
                                            aria-invalid={!!error}
                                            value={editingLine[key] ?? ''}
                                            onChange={(event) =>
                                                changeLine({
                                                    [key]:
                                                        mode === 'decimal'
                                                            ? event.target.value.replace(
                                                                  ',',
                                                                  '.',
                                                              )
                                                            : event.target
                                                                  .value,
                                                })
                                            }
                                        />
                                        <InputError message={error} />
                                    </label>
                                );
                            })}
                            <div className="grid min-w-0 gap-1.5">
                                <label htmlFor="estimate-wbs-target">
                                    Tujuan biaya di WBS
                                </label>
                                <Combobox
                                    id="estimate-wbs-target"
                                    label="Tujuan biaya di WBS"
                                    value={editingTarget}
                                    onValueChange={(value) => {
                                        const target = targets.get(value);
                                        if (value === '' || target) {
                                            changeLine({
                                                wbs_item_id:
                                                    target && !target.isGroup
                                                        ? value.slice(
                                                              'item:'.length,
                                                          )
                                                        : null,
                                                wbs_group_id: target?.isGroup
                                                    ? value.slice(
                                                          'group:'.length,
                                                      )
                                                    : null,
                                            });
                                        }
                                    }}
                                    options={[
                                        { value: '', label: 'Belum dipetakan' },
                                        ...(editingTarget &&
                                        !targets.has(editingTarget)
                                            ? [
                                                  {
                                                      value: editingTarget,
                                                      label: 'Tujuan perlu dipetakan ulang',
                                                  },
                                              ]
                                            : []),
                                        ...Array.from(
                                            targets,
                                            ([value, target]) => ({
                                                value,
                                                label: target.name,
                                                group: target.isGroup
                                                    ? 'Kelompok Konstruksi'
                                                    : target.group.name ||
                                                      'Kelompok baru',
                                            }),
                                        ),
                                    ]}
                                />
                                <InputError
                                    message={
                                        errors[
                                            `estimate.lines.${editingIndex}.wbs_item_id`
                                        ] ??
                                        errors[
                                            `estimate.lines.${editingIndex}.wbs_group_id`
                                        ]
                                    }
                                />
                            </div>
                            <label className="flex items-center gap-2 self-end pb-2">
                                <input
                                    type="checkbox"
                                    checked={
                                        editingLine.local_price_is_lump_sum
                                    }
                                    onChange={(event) =>
                                        changeLine({
                                            local_price_is_lump_sum:
                                                event.target.checked,
                                        })
                                    }
                                />
                                Harga lokal berupa total (lump sum)
                            </label>
                        </div>
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setEditing(null)}
                            >
                                Tutup rincian
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => {
                                    setField(
                                        'lines',
                                        value.lines.filter(
                                            (line) => line.id !== editing,
                                        ),
                                    );
                                    onClearErrors();
                                    setEditing(null);
                                }}
                            >
                                Hapus baris
                            </Button>
                        </div>
                    </fieldset>
                )}
                <div className="my-4 grid gap-3 sm:grid-cols-2">
                    <label>
                        Cari uraian atau tujuan WBS
                        <Input
                            type="search"
                            value={search}
                            onChange={(event) => {
                                setSearch(event.target.value);
                                setPage(0);
                            }}
                        />
                    </label>
                    <div className="grid min-w-0 gap-1.5">
                        <label htmlFor="estimate-work-group">
                            Kelompok pekerjaan
                        </label>
                        <Combobox
                            id="estimate-work-group"
                            label="Kelompok pekerjaan"
                            value={filter}
                            onValueChange={(value) => {
                                setFilter(value);
                                setPage(0);
                            }}
                            options={[
                                { value: '', label: 'Semua kelompok' },
                                ...groups.map(({ id, name }) => ({
                                    value: id,
                                    label: name,
                                })),
                            ]}
                        />
                    </div>
                </div>
                <div className="overflow-x-auto">
                    <table className="min-w-lg">
                        <thead>
                            <tr>
                                <th scope="col">Uraian</th>
                                <th scope="col">Tujuan WBS</th>
                                <th scope="col">Ekuivalen tersimpan</th>
                                <th scope="col">
                                    <span className="sr-only">Aksi</span>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {rows
                                .slice(
                                    currentPage * PAGE_SIZE,
                                    (currentPage + 1) * PAGE_SIZE,
                                )
                                .map(({ line, index, mapping, source }) => (
                                    <tr key={line.id}>
                                        <td>
                                            {line.description || 'Uraian baru'}
                                        </td>
                                        <td>
                                            {mapping?.name ??
                                                (mappingKey(line)
                                                    ? 'Perlu dipetakan ulang'
                                                    : 'Belum dipetakan')}
                                            {mapping && (
                                                <span className="block text-xs text-muted-foreground">
                                                    {mapping.isGroup
                                                        ? 'Kelompok Konstruksi'
                                                        : mapping.group.name}
                                                </span>
                                            )}
                                        </td>
                                        <td className="whitespace-nowrap tabular-nums">
                                            {money(source?.equivalent_idr)}
                                        </td>
                                        <td>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    setEditing(line.id)
                                                }
                                                aria-label={
                                                    'Edit ' +
                                                    (line.description ||
                                                        'baris ' + (index + 1))
                                                }
                                            >
                                                Edit
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                        </tbody>
                    </table>
                    {rows.length === 0 && (
                        <p>
                            {value.lines.length
                                ? 'Tidak ada baris yang cocok.'
                                : 'Belum ada rincian biaya.'}
                        </p>
                    )}
                </div>
                {lastPage > 0 && (
                    <div className="mt-4 flex flex-wrap items-center justify-between gap-2">
                        <span className="text-sm text-muted-foreground">
                            Halaman {currentPage + 1} dari {lastPage + 1}
                        </span>
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={currentPage === 0}
                                onClick={() => setPage(currentPage - 1)}
                            >
                                Sebelumnya
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                disabled={currentPage === lastPage}
                                onClick={() => setPage(currentPage + 1)}
                            >
                                Berikutnya
                            </Button>
                        </div>
                    </div>
                )}
            </section>
        </div>
    );
}
