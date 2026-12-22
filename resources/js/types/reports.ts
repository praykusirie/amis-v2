import { type Paginated } from '@/types';

export interface ReportFilterOption {
    value: string;
    label: string;
    group?: string;
    /** Subjects only: the class ids this subject applies to. */
    classes?: string[];
}

export interface ReportFilter {
    key: string;
    label: string;
    kind: 'select' | 'id' | 'text' | 'date';
    options: ReportFilterOption[];
    default: string | null;
    required: boolean;
}

export interface ReportColumn {
    key: string;
    label: string;
    type: 'text' | 'number' | 'date' | 'badge';
    default: boolean;
    sortable: boolean;
    sensitivity: 'standard' | 'personal' | 'sensitive';
    visible: boolean;
}

export type ReportRow = Record<string, string | number | null>;

export interface ReportMeta {
    source: 'frozen' | 'live' | null;
    problem: string | null;
    notes: string[];
}

export interface ReportShowProps {
    report: { key: string; group: string; groupLabel: string; title: string; description: string; formats: string[] };
    canExport: boolean;
    csrf: string;
    filters: ReportFilter[];
    values: Record<string, string>;
    explicit: Record<string, string>;
    columns: ReportColumn[];
    sort: { key?: string; dir?: 'asc' | 'desc' };
    per: number;
    perOptions: number[];
    missing: string[];
    meta: ReportMeta;
    rows: Paginated<ReportRow>;
    query: Record<string, string>;
    errors: Record<string, string>;
}

export interface ReportExportItem {
    id: string;
    title: string;
    format: 'csv' | 'xlsx' | 'pdf';
    status: 'queued' | 'running' | 'ready' | 'failed' | 'expired';
    rows: number;
    created_at: string | null;
    expires_at: string;
    message: string | null;
    download_url: string | null;
}
