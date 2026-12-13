export type Weight = string | number | null;
export type WorkRow = { id: string; name: string; weight?: Weight };
export type Stage = WorkRow & { children?: WorkRow[] };
export type LeafStage = {
    id: string;
    name: string;
    weight: number;
    parent_id: string | null;
    parent_name: string | null;
    local_weight: number | null;
};
export type Item = WorkRow & {
    weight_tons?: Weight;
    cancelled?: boolean;
    group_weight?: Weight;
    values?: Record<string, Weight>;
    progress?: number | null;
    contribution?: number | null;
    previous_progress?: number | null;
    previous?: Record<
        string,
        { value: number; period_id: number; period_label: string }
    >;
};
export type Group = {
    id: string;
    name: string;
    items: Item[];
    stages: Stage[];
    leaf_stages?: LeafStage[];
    type?: 'standard' | 'construction' | null;
    manual_project_weight?: Weight;
    project_weight?: Weight;
    weight?: number;
    progress?: number | null;
    contribution?: number | null;
};
export type Ship = {
    id: number;
    name: string;
    code: string;
    owner: string | null;
    yard: string;
    is_demo: boolean;
    start: string;
    end: string;
};
export type Period = {
    id: number;
    start: string;
    end: string;
    label: string | null;
    axis_label: string;
    target: Weight;
    revision: number;
    closed_at: string | null;
    actual: number | null;
    reported_actual: Weight;
    is_simulated: boolean;
    partial: boolean;
    deviation: number | null;
    measurement_count: number;
};
export type EstimateLineInput = {
    id: number;
    description: string;
    quantity: string | null;
    unit: string | null;
    local_price_idr: string | null;
    local_price_is_lump_sum: boolean;
    usd_unit_price: string | null;
    wbs_item_id: string | null;
    wbs_group_id: string | null;
};
export type EstimateLine = EstimateLineInput & {
    position: number;
    local_idr: string | null;
    import_usd: string | null;
    equivalent_idr: string | null;
};
export type EstimateInput = {
    exchange_rate_idr_per_usd: string | null;
    exchange_rate_date: string | null;
    exchange_rate_is_assumption: boolean;
    lines: EstimateLineInput[];
};
export type EstimateDraft = Omit<EstimateInput, 'lines'> & {
    lines: EstimateLine[];
    equivalent_idr: string | null;
    local_idr: string | null;
    import_usd: string | null;
};

export type SideView = { url: string; width: number; height: number };
export type Point = [number, number];
export type BlockAreas = Record<string, Point[]>;
export function stageLabel(stage: {
    name: string;
    parent_name?: string | null;
}): string {
    return stage.parent_name
        ? `${stage.parent_name} › ${stage.name}`
        : stage.name;
}

/**
 * The stages that take realization. The server sends them with effective weights;
 * a draft that was not calculated yet is flattened here for display only.
 */
export function leafStages(
    group: Pick<Group, 'stages' | 'leaf_stages'>,
): LeafStage[] {
    if (group.leaf_stages) {
        return group.leaf_stages;
    }

    return group.stages.flatMap((stage): LeafStage[] => {
        const children = stage.children ?? [];

        if (children.length === 0) {
            return [
                {
                    id: stage.id,
                    name: stage.name,
                    weight: Number(stage.weight ?? 0),
                    parent_id: null,
                    parent_name: null,
                    local_weight: null,
                },
            ];
        }

        return children.map((child) => ({
            id: child.id,
            name: child.name,
            weight:
                (Number(stage.weight ?? 0) * Number(child.weight ?? 0)) / 100,
            parent_id: stage.id,
            parent_name: stage.name,
            local_weight: Number(child.weight ?? 0),
        }));
    });
}

/** Realization of a stage group: its sub-stages weighted by their local weight. Null while none is measured. */
export function stageGroupProgress(
    leaves: LeafStage[],
    parentId: string,
    values: Record<string, Weight> | undefined,
): number | null {
    let progress: number | null = null;

    for (const leaf of leaves) {
        const value = values?.[leaf.id];

        if (leaf.parent_id === parentId && value != null && value !== '') {
            progress =
                (progress ?? 0) +
                (Number(leaf.local_weight ?? 0) * Number(value)) / 100;
        }
    }

    return progress;
}

export type MapBlock = {
    id: string;
    name: string;
    group: string;
    stages: string[];
};
export type BlockProgress = Record<
    string,
    {
        progress: number;
        period_label: string;
        stages: {
            name: string;
            parent_name?: string | null;
            weight: number;
            value: number | null;
        }[];
    }
>;

export function constructionBlocks(groups: Group[]): MapBlock[] {
    return groups
        .filter((group) => group.type === 'construction')
        .flatMap((group) =>
            group.items.map((item) => ({
                id: item.id,
                name: item.name ?? '',
                group: group.name ?? '',
                stages: leafStages(group).map(stageLabel),
            })),
        );
}

export const blockStatuses = {
    unmeasured: {
        label: 'Belum diukur',
        description: 'Belum ada realisasi yang disimpan.',
        shape: 'fill-slate-400/45 stroke-slate-600',
        swatch: 'border-slate-600 bg-slate-400/60',
    },
    low: {
        label: '0–30%',
        description: 'Realisasi 0% sampai 30%.',
        shape: 'fill-red-500/45 stroke-red-700',
        swatch: 'border-red-700 bg-red-500/60',
    },
    mid: {
        label: '31–70%',
        description: 'Realisasi di atas 30% sampai 70%.',
        shape: 'fill-amber-400/50 stroke-amber-600',
        swatch: 'border-amber-600 bg-amber-400/70',
    },
    high: {
        label: '71–100%',
        description: 'Realisasi di atas 70% sampai 100%.',
        shape: 'fill-green-500/45 stroke-green-700',
        swatch: 'border-green-700 bg-green-500/60',
    },
};

export function blockStatusOf(
    progress: number | null | undefined,
): keyof typeof blockStatuses {
    if (progress == null) {
        return 'unmeasured';
    }

    if (progress <= 30) {
        return 'low';
    }

    return progress <= 70 ? 'mid' : 'high';
}

export type SubmissionStatus = 'pending' | 'approved' | 'rejected';
export type SubmissionAttachment = {
    id: number;
    kind: 'photo' | 'document';
    name: string;
    mime: string | null;
    size: number;
    url: string;
};
export type Submission = {
    id: number;
    period_id: number;
    item: string;
    status: SubmissionStatus;
    stage: string;
    value: Weight;
    notes: string | null;
    submitted_by: number | null;
    submitted_by_name: string | null;
    submitted_at: string;
    reviewed_by_name: string | null;
    reviewed_at: string | null;
    review_note: string | null;
    attachments: SubmissionAttachment[];
};
export type PendingSubmission = Submission & {
    project_id: number;
    project_name: string;
    period_label: string;
    item_name: string;
    stage_name: string;
};

export type Monitoring = {
    submissions: Submission[];
    approvals: PendingSubmission[];
    sideView: SideView | null;
    blocks: MapBlock[];
    blockAreas: BlockAreas;
    blockStatus: BlockProgress;
    projects: Pick<Ship, 'name' | 'id' | 'owner'>[];
    project: Ship | null;
    draft: Group[];
    estimate: EstimateDraft | null;
    hasEstimate: boolean;
    estimateWeights: Record<string, number> | null;
    canImportFormBuilder: boolean;
    bac: string | null;
    revision: number;
    measuredItems: string[];
    section: string;
    period: Period | null;
    history: Period[];
    report: {
        groups: Group[];
        actual: number | null;
        measured: number;
        expected: number;
    };
};
export const sections = {
    ringkasan: 'Ringkasan',
    wbs: 'Struktur Pekerjaan dan Pengukuran Progres',
    builder: 'Form Builder',
    rencana: 'Perencanaan Progres Kurva S',
    input: 'Realisasi Progres Kurva S',
    approval: 'Persetujuan Realisasi',
    baru: 'Buat proyek',
};
export function money(
    value: string | null | undefined,
    currency: 'IDR' | 'USD' = 'IDR',
) {
    if (value == null) {
        return 'Belum ada data';
    }

    const [whole, fraction = '00'] = value.split('.');
    const formatted = new Intl.NumberFormat('id-ID').format(BigInt(whole));
    return (currency === 'IDR' ? 'Rp' : 'US$') + formatted + ',' + fraction;
}

export function percent(value: Weight | undefined, unit = '%') {
    return value == null
        ? 'Belum ada data'
        : Number(value).toLocaleString('id-ID', {
              minimumFractionDigits: 2,
              maximumFractionDigits: 2,
          }) + unit;
}
