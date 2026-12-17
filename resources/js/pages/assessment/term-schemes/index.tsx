import { DataTable, type Column } from '@/components/data-table/data-table';
import { FormActions } from '@/components/form/form-actions';
import { SelectField } from '@/components/form/select-field';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type LevelTerm, type Term, type YearGroup } from '@/types';
import { type EntryKind, type LevelTermScheme, type SchemeVersion } from '@/types/assessment';
import { Head, useForm } from '@inertiajs/react';

interface TermRow extends LevelTerm {
    term: Term & { academic_year?: { year_label: string } };
}

interface Props {
    terms: TermRow[];
    yearGroups: YearGroup[];
    versions: SchemeVersion[];
    links: LevelTermScheme[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Term schemes', href: '/assessment/term-schemes' }];

const kinds: Record<EntryKind, string> = { numeric: 'Marks', cpa: 'Music, Art and PE ratings', skill: 'Skill ratings' };

export default function TermSchemesIndex({ terms, yearGroups, versions, links }: Props) {
    const form = useForm({ level_term_id: '', year_group_id: '', entry_kind: '' as EntryKind | '', scheme_version_id: '' });
    const { data, setData, errors } = form;

    const termName = (id: number) => {
        const t = terms.find((x) => x.id === id);

        return t ? `${t.term.name} ${t.term.academic_year?.year_label ?? ''} (${t.level})` : '—';
    };
    const groupName = (id: number) => yearGroups.find((g) => g.id === id)?.name ?? '—';
    const versionName = (id: number) => {
        const v = versions.find((x) => x.id === id);

        return v ? `${v.scheme?.name}, version ${v.version}` : '—';
    };

    const group = yearGroups.find((g) => String(g.id) === data.year_group_id);
    const fitting = versions.filter(
        (v) => v.scheme?.section_id === group?.section_id && (v.scheme?.result_type === 'ratings_only') === (data.entry_kind !== 'numeric'),
    );
    const lock = (l: LevelTermScheme) =>
        l.locked_at ? <StatusPill variant="inactive">Locked: marks entered</StatusPill> : <StatusPill variant="active">Can change</StatusPill>;

    const columns: Column<LevelTermScheme>[] = [
        { id: 'term', header: 'Term', cell: (l) => termName(l.level_term_id) },
        { id: 'group', header: 'Year group', cell: (l) => groupName(l.year_group_id) },
        { id: 'kind', header: 'Type', cell: (l) => kinds[l.entry_kind] },
        { id: 'scheme', header: 'Scheme', cell: (l) => <span className="font-medium">{versionName(l.scheme_version_id)}</span> },
        { id: 'lock', header: 'Status', cell: lock },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Term schemes" />
            <div className="space-y-6 px-4 py-6 sm:px-6">
                <PageHeader title="Term schemes" description="Which scheme each year group uses in the current and coming terms." />

                <form
                    noValidate
                    className="max-w-2xl space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/assessment/term-schemes', { preserveScroll: true });
                    }}
                >
                    <SelectField
                        id="level_term_id"
                        label="Term"
                        required
                        placeholder={terms.length ? 'Select term' : 'No open term: set up the academic year first'}
                        value={data.level_term_id}
                        onChange={(v) => setData('level_term_id', v)}
                        options={terms.map((t) => ({ value: String(t.id), label: termName(t.id) }))}
                        error={errors.level_term_id}
                    />
                    <SelectField
                        id="year_group_id"
                        label="Year group"
                        required
                        placeholder="Select year group"
                        value={data.year_group_id}
                        onChange={(v) => setData({ ...data, year_group_id: v, scheme_version_id: '' })}
                        options={yearGroups.map((g) => ({ value: String(g.id), label: g.name }))}
                        error={errors.year_group_id}
                    />
                    <SelectField
                        id="entry_kind"
                        label="Type"
                        required
                        placeholder="Select type"
                        value={data.entry_kind}
                        onChange={(v) => setData({ ...data, entry_kind: v as EntryKind, scheme_version_id: '' })}
                        options={Object.entries(kinds).map(([value, label]) => ({ value, label }))}
                        error={errors.entry_kind}
                    />
                    <SelectField
                        id="scheme_version_id"
                        label="Scheme"
                        required
                        placeholder={group && data.entry_kind ? 'Select scheme' : 'Choose year group and type first'}
                        value={data.scheme_version_id}
                        onChange={(v) => setData('scheme_version_id', v)}
                        options={fitting.map((v) => ({ value: String(v.id), label: versionName(v.id) }))}
                        error={errors.scheme_version_id}
                    />
                    <FormActions processing={form.processing} submitLabel="Set scheme" processingLabel="Saving…" />
                </form>

                <DataTable
                    caption="Schemes set for terms"
                    columns={columns}
                    rows={links}
                    getRowKey={(l) => l.id}
                    mobileCard={(l) => (
                        <div className="space-y-1">
                            <p className="font-medium">{versionName(l.scheme_version_id)}</p>
                            <p className="text-muted-foreground text-sm">
                                {termName(l.level_term_id)} · {groupName(l.year_group_id)} · {kinds[l.entry_kind]}
                            </p>
                            {lock(l)}
                        </div>
                    )}
                    empty={{ title: 'No schemes set yet', description: 'Choose a term, year group, type and scheme above.' }}
                />
            </div>
        </AppLayout>
    );
}
