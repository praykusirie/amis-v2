import { EmptyState } from '@/components/empty-state';
import { PlanningText } from '@/components/planning-text';
import { StatusPill, type StatusVariant } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import PortalLayout from '@/layouts/portal-layout';
import { formatDay, formatSize } from '@/lib/portal-dates';
import { type PortalChild, type PortalHomeworkPost, type PortalSwitcherChild } from '@/types/portal';
import { Head } from '@inertiajs/react';
import { BookOpen, Download } from 'lucide-react';

interface Props {
    child: PortalChild;
    switcher: PortalSwitcherChild[];
    posts: PortalHomeworkPost[];
}

const DUE: Record<Exclude<PortalHomeworkPost['state'], 'none' | 'open'>, { variant: StatusVariant; label: string }> = {
    overdue: { variant: 'warning', label: 'Overdue' },
    soon: { variant: 'pending', label: 'Due soon' },
};

/** Homework and worksheets for one child, read only. Files download through the portal route (never a stored path). */
export default function PortalHomework({ child, switcher, posts }: Props) {
    return (
        <PortalLayout switcher={switcher} childId={child.id} tab="homework">
            <Head title={`Homework: ${child.name}`} />
            <h1 className="mb-4 text-2xl font-bold tracking-tight">Homework</h1>

            {posts.length === 0 ? (
                <EmptyState
                    icon={BookOpen}
                    title="No homework yet"
                    description={child.class ? `Nothing posted for ${child.class} yet.` : 'Homework and worksheets from the teachers appear here.'}
                />
            ) : (
                <ul className="space-y-3">
                    {posts.map((p) => (
                        <li key={p.uuid} className="bg-card rounded-xl border p-4">
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="min-w-0 flex-1 text-base font-semibold">{p.title}</h2>
                                {(p.state === 'overdue' || p.state === 'soon') && (
                                    <StatusPill variant={DUE[p.state].variant}>{DUE[p.state].label}</StatusPill>
                                )}
                            </div>
                            <p className="text-muted-foreground mt-1 text-sm">
                                {p.subject} · {p.kind === 'worksheet' ? 'Worksheet' : 'Homework'}
                                {p.due_date ? ` · Due ${formatDay(p.due_date)}` : ''} · Updated {formatDay(p.updated_on)}
                            </p>
                            {p.instructions && (
                                <div className="mt-3">
                                    <PlanningText value={p.instructions} />
                                </div>
                            )}
                            {p.files.length > 0 && (
                                <ul className="mt-3 space-y-2" aria-label="Files">
                                    {p.files.map((f) => (
                                        <li key={f.uuid}>
                                            <Button
                                                variant="outline"
                                                asChild
                                                className="h-auto min-h-11 w-full justify-start py-2 text-left whitespace-normal"
                                            >
                                                <a href={`/portal/children/${child.id}/homework/${p.uuid}/files/${f.uuid}`}>
                                                    <Download aria-hidden />
                                                    <span className="min-w-0 flex-1 break-words">{f.name}</span>
                                                    <span className="text-muted-foreground text-xs uppercase">
                                                        {f.ext} · {formatSize(f.size)}
                                                    </span>
                                                </a>
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </PortalLayout>
    );
}
