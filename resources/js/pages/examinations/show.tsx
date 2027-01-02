import { TextField } from '@/components/form/text-field';
import { PageHeader } from '@/components/page-header';
import { PlanningText } from '@/components/planning-text';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Check, Download, FileText, Save, Upload, X } from 'lucide-react';
import { useState } from 'react';
import { DecisionDialog, type Decision } from './decision-dialog';
import { NeededBy, PaperStatusPill, TypeChip, type PaperRow } from './status';

interface Props {
    paper: PaperRow & {
        instructions: string | null;
        file_name: string | null;
        size_kb: number;
        submitted_by: string | null;
        /** The review fields are null for a print coordinator. */
        comment: string | null;
        reviewed_by: string | null;
        reviewed_at: string | null;
        replaces: string | null;
        replaced_by: string | null;
    };
    can_review: boolean;
    can_resubmit: boolean;
    /** The list this person came from. */
    back: { title: string; href: string };
    can_change_copies: boolean;
    max_copies: number;
    downloads: { name: string; at: string }[] | null;
}

export default function ExamShow({ paper, can_change_copies, can_review, can_resubmit, back, max_copies, downloads }: Props) {
    const [decision, setDecision] = useState<Decision | null>(null);
    const errors = usePage().props.errors as Record<string, string>;
    const form = useForm({ copies_required: String(paper.copies) });
    const breadcrumbs: BreadcrumbItem[] = [back, { title: paper.title, href: '#' }];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={paper.title} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={paper.title}
                    description={`${paper.class}, ${paper.subject}.${paper.submitted_by ? ` Sent by ${paper.submitted_by}.` : ''}`}
                    action={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline" className="max-md:h-11">
                                <a href={`/exams/${paper.uuid}/file`} download>
                                    <Download aria-hidden /> Download
                                </a>
                            </Button>
                            {can_review && (
                                <>
                                    <Button
                                        variant="outline"
                                        className="max-md:h-11"
                                        onClick={() => setDecision({ url: `/exams/${paper.uuid}/review`, decision: 'rejected', name: paper.title })}
                                    >
                                        <X aria-hidden /> Reject
                                    </Button>
                                    <Button
                                        className="max-md:h-11"
                                        onClick={() => setDecision({ url: `/exams/${paper.uuid}/review`, decision: 'approved', name: paper.title })}
                                    >
                                        <Check aria-hidden /> Approve
                                    </Button>
                                </>
                            )}
                            {can_resubmit && (
                                <Button asChild className="max-md:h-11">
                                    <Link href={`/exams/${paper.uuid}/resubmit`}>
                                        <Upload aria-hidden /> Send again
                                    </Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                {errors.comment && (
                    <p role="alert" className="text-destructive mb-4 text-sm">
                        {errors.comment}
                    </p>
                )}
                <div className="bg-card space-y-4 rounded-xl border p-5">
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <TypeChip type={paper.type} />
                        <PaperStatusPill status={paper.status} />
                        <span>{paper.copies_printed ? `${paper.copies_printed} of ${paper.copies} copies printed` : `${paper.copies} copies`}</span>
                        <span>Needed by</span>
                        <NeededBy date={paper.needed_by} past={paper.past_needed_by} />
                    </div>
                    {paper.reviewed_by && (
                        <div className="text-sm">
                            <h2 className="mb-1 font-semibold">Review</h2>
                            <p className="text-muted-foreground">
                                {paper.reviewed_by}, {paper.reviewed_at}
                            </p>
                            {paper.comment && <p className="whitespace-pre-line">{paper.comment}</p>}
                        </div>
                    )}
                    {(paper.replaces || paper.replaced_by) && (
                        <p className="flex flex-wrap gap-4 text-sm">
                            {paper.replaces && (
                                <Link href={`/exams/${paper.replaces}`} className="underline">
                                    Earlier version
                                </Link>
                            )}
                            {paper.replaced_by && (
                                <Link href={`/exams/${paper.replaced_by}`} className="underline">
                                    Newer version
                                </Link>
                            )}
                        </p>
                    )}
                    <p className="flex items-center gap-2 text-sm">
                        <FileText className="text-muted-foreground size-4 shrink-0" aria-hidden />
                        <span className="min-w-0 truncate">{paper.file_name ?? (paper.type === 'exam' ? 'Exam paper' : 'Worksheet')}</span>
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

                <DecisionDialog decision={decision} onClose={() => setDecision(null)} field="comment" label="Comment" />
            </div>
        </AppLayout>
    );
}
