import { ConfirmDialog } from '@/components/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { PlanningText } from '@/components/planning-text';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download, FileText, Pencil, Undo2, Users } from 'lucide-react';
import { useState } from 'react';
import { DuePill, type PostRow } from './index';

interface Props {
    post: PostRow & {
        instructions: string | null;
        withdraw_reason: string | null;
        withdrawn_at: string | null;
        version: number;
        attachments: { uuid: string; name: string; ext: string; size_kb: number }[];
    };
    visible_to: number;
    can_edit: boolean;
    can_withdraw: boolean;
    can_download: boolean;
}

export default function HomeworkShow({ post, visible_to, can_edit, can_withdraw, can_download }: Props) {
    const errors = usePage().props.errors as Record<string, string>;
    const [withdrawing, setWithdrawing] = useState(false);
    const [reason, setReason] = useState('');
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Homework', href: '/homework' },
        { title: post.title, href: '#' },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={post.title} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title={post.title}
                    description={`${post.class}, ${post.subject}. Posted by ${post.author ?? 'a teacher'}.`}
                    action={
                        <div className="flex flex-wrap gap-2">
                            {can_edit && (
                                <Button variant="outline" asChild className="max-md:h-11">
                                    <Link href={`/homework/${post.uuid}/edit`}>
                                        <Pencil aria-hidden /> Edit
                                    </Link>
                                </Button>
                            )}
                            {can_withdraw && (
                                <Button variant="outline" className="max-md:h-11" onClick={() => setWithdrawing(true)}>
                                    <Undo2 aria-hidden /> Withdraw
                                </Button>
                            )}
                        </div>
                    }
                />

                <div className="space-y-4 rounded-xl border bg-white p-5 dark:bg-transparent">
                    <div className="flex flex-wrap items-center gap-2">
                        {post.status === 'active' ? (
                            <StatusPill variant="success">Posted</StatusPill>
                        ) : (
                            <StatusPill variant="inactive">Withdrawn</StatusPill>
                        )}
                        <DuePill state={post.due_state} />
                        <span className="text-sm">{post.kind === 'homework' ? 'Homework' : 'Worksheet'}</span>
                        <span className="text-sm">{post.due_date ? `Due ${post.due_date}` : 'No due date'}</span>
                    </div>
                    <p className="text-muted-foreground flex items-center gap-1.5 text-sm">
                        <Users className="size-4" aria-hidden /> Visible to {visible_to} {visible_to === 1 ? 'pupil' : 'pupils'}
                        {visible_to === 0 && ' (nobody is enrolled in this subject yet)'}
                    </p>
                    <p className="text-muted-foreground text-sm">Updated {post.updated}</p>
                    {post.status === 'withdrawn' && post.withdraw_reason && (
                        <p className="text-sm">
                            Withdrawn on {post.withdrawn_at}. Reason: {post.withdraw_reason}
                        </p>
                    )}
                    <div>
                        <h2 className="mb-1 text-sm font-semibold">Instructions</h2>
                        <PlanningText value={post.instructions} />
                    </div>
                    <div>
                        <h2 className="mb-2 text-sm font-semibold">Files</h2>
                        {post.attachments.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No files attached.</p>
                        ) : (
                            <ul className="space-y-2">
                                {post.attachments.map((a) => (
                                    <li key={a.uuid} className="flex items-center gap-2 rounded-md border px-3 py-2 text-sm">
                                        <FileText className="text-muted-foreground size-4 shrink-0" aria-hidden />
                                        <span className="min-w-0 flex-1 truncate">{a.name}</span>
                                        <span className="text-muted-foreground shrink-0">{a.size_kb} KB</span>
                                        {can_download && (
                                            <Button variant="outline" size="sm" asChild className="max-md:h-11">
                                                <a href={`/homework/${post.uuid}/files/${a.uuid}`} download>
                                                    <Download aria-hidden /> Download
                                                </a>
                                            </Button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                </div>
            </div>

            <ConfirmDialog
                open={withdrawing}
                onOpenChange={(o) => {
                    setWithdrawing(o);
                    if (!o) setReason('');
                }}
                title="Withdraw this post?"
                description="Parents stop seeing it at once. The files stay on the server and the post stays in this list as withdrawn."
                confirmLabel="Withdraw"
                destructive
                confirmDisabled={reason.trim().length < 10}
                onConfirm={() => router.post(`/homework/${post.uuid}/withdraw`, { reason }, { preserveScroll: true })}
            >
                <FormField id="reason" label="Reason" required helper="At least 10 characters." error={errors.reason}>
                    {(c) => <Textarea {...c} rows={3} maxLength={1000} value={reason} onChange={(e) => setReason(e.target.value)} />}
                </FormField>
            </ConfirmDialog>
        </AppLayout>
    );
}
