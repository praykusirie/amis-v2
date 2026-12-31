import { DataTable, type Column } from '@/components/data-table/data-table';
import { FormField } from '@/components/form/form-field';
import { SelectField } from '@/components/form/select-field';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { type OpenWindow } from './index';

interface Excuse {
    id: number;
    window: string;
    class: string;
    subject: string;
    reason: string;
    status: 'pending' | 'approved' | 'rejected';
    note: string | null;
    used: boolean;
    expired: boolean;
}

interface Props {
    excuses: Excuse[];
    windows: OpenWindow[];
    pairs: { key: string; class_id: number; subject_id: number; section_id: number; label: string }[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Exam papers', href: '/exams' },
    { title: 'Late requests', href: '/exams/excuses' },
];

function ExcusePill({ row }: { row: Excuse }) {
    if (row.used) return <StatusPill variant="inactive">Used</StatusPill>;
    if (row.expired) return <StatusPill variant="inactive">Expired</StatusPill>;
    if (row.status === 'approved') return <StatusPill variant="success">Approved, send your paper</StatusPill>;
    return row.status === 'rejected' ? <StatusPill variant="warning">Refused</StatusPill> : <StatusPill variant="pending">Waiting</StatusPill>;
}

export default function ExamExcuses({ excuses, windows, pairs }: Props) {
    const form = useForm({ window_id: '', pair: '', reason: '' });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const window = windows.find((w) => String(w.id) === data.window_id);

    const columns: Column<Excuse>[] = [
        { id: 'window', header: 'Window', cell: (r) => <span className="font-medium">{r.window}</span> },
        { id: 'class', header: 'Class', cell: (r) => `${r.class}, ${r.subject}` },
        { id: 'reason', header: 'Your reason', cell: (r) => <span className="whitespace-pre-line">{r.reason}</span> },
        { id: 'note', header: 'Reply', cell: (r) => r.note },
        { id: 'status', header: 'Status', cell: (r) => <ExcusePill row={r} /> },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Late requests" />
            <div className="space-y-6 px-4 py-6 sm:px-6">
                <PageHeader title="Late requests" description="Ask to send a paper after a window has closed. One approval is for one paper." />

                {windows.length > 0 && (
                    <form
                        noValidate
                        className="bg-card grid gap-4 rounded-xl border p-5 sm:grid-cols-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            const pair = pairs.find((p) => p.key === data.pair);
                            form.transform((d) => ({
                                window_id: d.window_id,
                                reason: d.reason,
                                class_id: pair?.class_id,
                                subject_id: pair?.subject_id,
                            }));
                            form.post('/exams/excuses', { preserveScroll: true, onSuccess: () => form.reset() });
                        }}
                    >
                        <SelectField
                            id="window_id"
                            label="Closed window"
                            required
                            placeholder="Choose a window"
                            value={data.window_id}
                            onChange={(v) => setData((d) => ({ ...d, window_id: v, pair: '' }))}
                            options={windows.map((w) => ({ value: String(w.id), label: `${w.title}, ${w.section}. Closed ${w.closes}` }))}
                            error={errors.window_id}
                        />
                        <SelectField
                            id="class_id"
                            label="Class and subject"
                            required
                            placeholder={window ? 'Choose a class and subject' : 'Choose a window first'}
                            value={data.pair}
                            onChange={(v) => setData('pair', v)}
                            options={pairs.filter((p) => p.section_id === window?.section_id).map((p) => ({ value: p.key, label: p.label }))}
                            error={errors.class_id ?? errors.subject_id}
                        />
                        <div className="sm:col-span-2">
                            <FormField id="reason" label="Reason" required error={errors.reason}>
                                {(c) => (
                                    <Textarea
                                        {...c}
                                        rows={3}
                                        maxLength={2000}
                                        value={data.reason}
                                        onChange={(e) => setData('reason', e.target.value)}
                                    />
                                )}
                            </FormField>
                        </div>
                        <div className="sm:col-span-2">
                            <Button type="submit" loading={form.processing} loadingText="Saving…" className="max-md:h-11">
                                <Send aria-hidden /> Ask for approval
                            </Button>
                        </div>
                    </form>
                )}

                <ListCard>
                    <DataTable
                        flush
                        caption="Your late requests"
                        columns={columns}
                        rows={excuses}
                        getRowKey={(r) => r.id}
                        mobileCard={(r) => (
                            <div className="space-y-1">
                                <p className="font-medium">{r.window}</p>
                                <p className="text-muted-foreground text-sm">
                                    {r.class}, {r.subject}
                                </p>
                                <p className="text-sm whitespace-pre-line">{r.reason}</p>
                                {r.note && <p className="text-sm">Reply: {r.note}</p>}
                                <ExcusePill row={r} />
                            </div>
                        )}
                        empty={{ title: 'No late requests', description: 'You have not asked to send a late paper.' }}
                    />
                </ListCard>
            </div>
        </AppLayout>
    );
}
