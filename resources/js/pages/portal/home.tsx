import { EmptyState } from '@/components/empty-state';
import { ChildAvatar } from '@/components/portal/child-avatar';
import { StatusPill } from '@/components/status-pill';
import PortalLayout from '@/layouts/portal-layout';
import { type PortalChild, type PortalSwitcherChild } from '@/types/portal';
import { Head, Link } from '@inertiajs/react';
import { Users } from 'lucide-react';

type HomeChild = PortalChild & { cards: number };

/** The family overview: one card per child. Real data only: name, class, section, photo and a report card chip. */
export default function PortalHome({ children, switcher }: { children: HomeChild[]; switcher: PortalSwitcherChild[] }) {
    return (
        <PortalLayout switcher={switcher}>
            <Head title="Your children" />
            <h1 className="mb-4 text-2xl font-bold tracking-tight">Your children</h1>
            {children.length === 0 ? (
                <EmptyState
                    icon={Users}
                    title="No children linked yet"
                    description="When the school office links your child to your account, they appear here."
                />
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2" aria-label="Your children">
                    {children.map((c) => (
                        <li key={c.id}>
                            <Link
                                href={`/portal/children/${c.id}`}
                                className="bg-card hover:bg-muted/40 flex min-h-11 items-center gap-3 rounded-xl border p-4 focus-visible:ring-2"
                            >
                                <ChildAvatar child={c} hasPhoto={c.has_photo} />
                                <span className="min-w-0 flex-1">
                                    <span className="block truncate font-medium">{c.name}</span>
                                    <span className="text-muted-foreground block truncate text-sm">
                                        {[c.class, c.section].filter(Boolean).join(' · ') || 'Class not set'}
                                    </span>
                                </span>
                                {c.cards > 0 && (
                                    <StatusPill variant="success">{c.cards === 1 ? '1 report card' : `${c.cards} report cards`}</StatusPill>
                                )}
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </PortalLayout>
    );
}
