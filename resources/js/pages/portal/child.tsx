import { ChildAvatar } from '@/components/portal/child-avatar';
import { StatusPill } from '@/components/status-pill';
import PortalLayout from '@/layouts/portal-layout';
import { formatDay } from '@/lib/portal-dates';
import { type PortalChild, type PortalSwitcherChild } from '@/types/portal';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CalendarCheck, CalendarDays, ChevronRight, FileText, GraduationCap, Megaphone, Wallet } from 'lucide-react';

/** One child's overview: who they are and where to go. No marks and no attendance here. */
export default function PortalChildPage({
    child,
    switcher,
    cards,
    homework,
}: {
    child: PortalChild;
    switcher: PortalSwitcherChild[];
    cards: number;
    homework: { open: number; next_due: string | null };
}) {
    const links = [
        { href: `/portal/children/${child.id}/report-cards`, label: 'Report cards', icon: FileText },
        { href: `/portal/children/${child.id}/results`, label: 'Results', icon: GraduationCap },
        { href: `/portal/children/${child.id}/attendance`, label: 'Attendance', icon: CalendarCheck },
        { href: `/portal/children/${child.id}/homework`, label: 'Homework', icon: BookOpen },
        { href: `/portal/children/${child.id}/exams`, label: 'Exam timetable', icon: CalendarDays },
        { href: `/portal/children/${child.id}/fees`, label: 'Fees', icon: Wallet },
        { href: `/portal/children/${child.id}/notices`, label: 'Notices', icon: Megaphone },
    ];
    return (
        <PortalLayout switcher={switcher} childId={child.id} tab="">
            <Head title={child.name} />
            <div className="bg-card mb-4 flex items-center gap-4 rounded-xl border p-4">
                <ChildAvatar child={child} hasPhoto={child.has_photo} className="size-16 text-lg" />
                <div className="min-w-0">
                    <h1 className="truncate text-2xl font-bold tracking-tight">{child.name}</h1>
                    <p className="text-muted-foreground text-sm">{[child.class, child.section].filter(Boolean).join(' · ') || 'Class not set'}</p>
                    {homework.open > 0 && (
                        <p className="text-muted-foreground mt-2 text-sm">
                            {homework.open === 1 ? '1 open homework item' : `${homework.open} open homework items`}
                            {homework.next_due ? `, next due ${formatDay(homework.next_due)}` : ''}
                        </p>
                    )}
                    {cards > 0 && (
                        <div className="mt-2">
                            <StatusPill variant="success">{cards === 1 ? '1 report card' : `${cards} report cards`}</StatusPill>
                        </div>
                    )}
                </div>
            </div>
            <ul className="bg-card divide-y rounded-xl border" aria-label="Sections">
                {links.map((l) => (
                    <li key={l.href}>
                        <Link href={l.href} className="flex min-h-14 items-center gap-3 p-4 focus-visible:ring-2">
                            <l.icon aria-hidden className="text-primary size-5" />
                            <span className="flex-1 font-medium">{l.label}</span>
                            <ChevronRight aria-hidden className="text-muted-foreground size-4" />
                        </Link>
                    </li>
                ))}
            </ul>
        </PortalLayout>
    );
}
