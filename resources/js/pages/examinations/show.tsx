import { TextField } from '@/components/form/text-field';
import { PageHeader } from '@/components/page-header';
import { PlanningText } from '@/components/planning-text';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import { Download, FileText, Save } from 'lucide-react';
import { NeededBy, PaperStatusPill, type PaperRow } from './status';

interface Props {
    paper: PaperRow & { instructions: string | null; file_name: string; size_kb: number; submitted_by: string | null };
    can_change_copies: boolean;
    max_copies: number;
    downloads: { name: string; at: string }[] | null;
}

export default function ExamShow({ paper, can_change_copies, max_copies, downloads }: Props) {
    const form = useForm({ copies_required: String(paper.copies) });
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Exam papers', href: '/exams' },
        { title: paper.title, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={paper.title} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={paper.title}
                    description={`${paper.class}, ${paper.subject}. Sent by ${paper.submitted_by ?? 'a teacher'}.`}
                    action={
                        <Button asChild className="max-md:h-11">
                            <a href={`/exams/${paper.uuid}/file`} download>
                                <Download aria-hidden /> Download
                            </a>
                        </Button>
                    }
                />

                <div className="bg-card space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <PaperStatusPill status={paper.status} />
                        <span>{paper.copies} copies</span>
                        <span>Needed by</span>
                        <NeededBy date={paper.needed_by} past={paper.past_needed_by} />
                    </div>
                    <p className="flex items-center gap-2 text-sm">
                        <FileText className="text-muted-foreground size-4 shrink-0" aria-hidden />
                        <span className="min-w-0 truncate">{paper.file_name}</span>
                        <span className="text-muted-foreground shrink-0">{paper.size_kb} KB</span>
                    </p>
                    <div>
                        <h2 className="mb-1 text-sm font-semibold">Printing instructions</h2>
                        {paper.instructions ? <PlanningText value={paper.instructions} /> : <p className="text-muted-foreground text-sm">None.</p>}
                    </div>
                    {can_change_copies && (
                        <form
                            noValidate
                            className="flex flex-wrap items-end gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.put(`/exams/${paper.uuid}/copies`, { preserveScroll: true });
                            }}
                        >
                            <TextField
                                id="copies_required"
                                label="Change copies"
                                type="number"
                                inputMode="numeric"
                                helper={`1 to ${max_copies}, until a reviewer decides.`}
                                value={form.data.copies_required}
                                onChange={(v) => form.setData('copies_required', v)}
                                error={form.errors.copies_required}
                            />
                            <Button type="submit" variant="outline" loading={form.processing} loadingText="Saving…" className="max-md:h-11">
                                <Save aria-hidden /> Save copies
                            </Button>
                        </form>
                    )}
                </div>

                {downloads && (
                    <div className="bg-card mt-6 rounded-xl border p-5">
                        <h2 className="mb-2 text-sm font-semibold">Downloads</h2>
                        {downloads.length === 0 ? (
                            <p className="text-muted-foreground text-sm">Nobody has downloaded this paper.</p>
                        ) : (
                            <ul className="space-y-1 text-sm">
                                {downloads.map((d, i) => (
                                    <li key={i} className="flex flex-wrap justify-between gap-2">
                                        <span>{d.name}</span>
                                        <span className="text-muted-foreground">{d.at}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
