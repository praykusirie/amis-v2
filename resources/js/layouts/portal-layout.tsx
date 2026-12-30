import { ChildSwitcher } from '@/components/portal/child-switcher';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Toaster } from '@/components/ui/sonner';
import { useFlashToast } from '@/hooks/use-flash-toast';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { type PortalSwitcherChild, type PortalTab } from '@/types/portal';
import { Link, usePage } from '@inertiajs/react';
import {
    BookOpen,
    CalendarCheck,
    ChevronDown,
    FileText,
    GraduationCap,
    Home,
    LogOut,
    Settings,
    User as UserIcon,
    type LucideIcon,
} from 'lucide-react';
import { type ReactNode } from 'react';

type Tab = PortalTab;

/** `short` is the phone label: five 44 px targets at 375 px, so a long label is shortened rather than the target shrunk. */
const TABS: { key: Tab; label: string; short: string; icon: LucideIcon }[] = [
    { key: '', label: 'Overview', short: 'Overview', icon: Home },
    { key: 'report-cards', label: 'Report cards', short: 'Reports', icon: FileText },
    { key: 'results', label: 'Results', short: 'Results', icon: GraduationCap },
    { key: 'attendance', label: 'Attendance', short: 'Attendance', icon: CalendarCheck },
    { key: 'homework', label: 'Homework', short: 'Homework', icon: BookOpen },
];

/** Behind one "More" entry on desktop; on the phone they are reached from the overview, so the bottom bar keeps five targets. */
const MORE: { key: Tab; label: string }[] = [
    { key: 'exams', label: 'Exam timetable' },
    { key: 'fees', label: 'Fees' },
    { key: 'notices', label: 'Notices' },
];

interface Props {
    children: ReactNode;
    switcher: PortalSwitcherChild[];
    /** The selected child; absent on the family overview. */
    childId?: number;
    tab?: Tab;
}

/**
 * The parent portal frame: no staff sidebar, no navigation config, no global search.
 * Phone: top bar with the child switcher and a bottom tab bar. Desktop: the same tabs along the top.
 */
export default function PortalLayout({ children, switcher, childId, tab = '' }: Props) {
    const { auth } = usePage<SharedData>().props;
    const flashError = useFlashToast();
    const base = childId ? `/portal/children/${childId}` : null;
    const href = (t: Tab) => (base ? `${base}${t ? `/${t}` : ''}` : '/portal');
    const tabClass = (active: boolean) =>
        cn(
            'flex min-h-11 items-center gap-2 rounded-lg px-3 text-sm font-medium focus-visible:ring-2 focus-visible:ring-offset-2',
            active ? 'bg-primary/10 text-primary' : 'text-muted-foreground hover:text-foreground',
        );

    return (
        <div className="bg-background min-h-screen">
            <a
                href="#portal-main"
                className="focus:bg-background sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:px-3 focus:py-2"
            >
                Skip to content
            </a>
            <Toaster visibleToasts={3} closeButton />
            <div role="alert" className="sr-only">
                {flashError}
            </div>
            <header className="bg-card sticky top-0 z-30 border-b">
                <div className="mx-auto flex max-w-5xl items-center gap-3 px-4 py-2">
                    <Link href="/portal" className="text-primary min-h-11 content-center font-bold">
                        AMIS
                    </Link>
                    <div className="min-w-0 flex-1">
                        <ChildSwitcher items={switcher} currentId={childId} tab={tab} />
                    </div>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button variant="ghost" size="icon" className="size-11" aria-label="Your account">
                                <UserIcon aria-hidden />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" className="min-w-48">
                            <p className="text-muted-foreground truncate px-2 py-1.5 text-sm">{auth.user.name}</p>
                            <DropdownMenuItem asChild className="min-h-11">
                                <Link href="/settings/profile">
                                    <Settings aria-hidden /> Settings
                                </Link>
                            </DropdownMenuItem>
                            <DropdownMenuItem asChild className="min-h-11">
                                <Link method="post" href="/logout" as="button" className="w-full">
                                    <LogOut aria-hidden /> Sign out
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
                {base && (
                    <nav aria-label="Child sections" className="mx-auto hidden max-w-5xl gap-1 px-4 pb-2 md:flex">
                        {TABS.map((t) => (
                            <Link
                                key={t.label}
                                href={href(t.key)}
                                className={tabClass(t.key === tab)}
                                aria-current={t.key === tab ? 'page' : undefined}
                            >
                                <t.icon aria-hidden className="size-4" /> {t.label}
                            </Link>
                        ))}
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button variant="ghost" className={cn(tabClass(MORE.some((m) => m.key === tab)), 'h-auto')}>
                                    More <ChevronDown aria-hidden className="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="start" className="min-w-48">
                                {MORE.map((m) => (
                                    <DropdownMenuItem key={m.key} asChild className="min-h-11">
                                        <Link href={href(m.key)} aria-current={m.key === tab ? 'page' : undefined}>
                                            {m.label}
                                        </Link>
                                    </DropdownMenuItem>
                                ))}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </nav>
                )}
            </header>

            <main id="portal-main" className="mx-auto max-w-5xl scroll-mt-24 px-4 py-6 pb-24 md:pb-8">
                {children}
            </main>

            {base && (
                <nav aria-label="Child sections" className="bg-card fixed inset-x-0 bottom-0 z-30 flex justify-around border-t md:hidden">
                    {TABS.map((t) => (
                        <Link
                            key={t.label}
                            href={href(t.key)}
                            className={cn(
                                tabClass(t.key === tab),
                                'min-h-14 min-w-0 flex-1 flex-col justify-center gap-0.5 rounded-none px-0.5 text-xs',
                            )}
                            aria-current={t.key === tab ? 'page' : undefined}
                        >
                            <t.icon aria-hidden className="size-5" /> {t.short}
                        </Link>
                    ))}
                </nav>
            )}
        </div>
    );
}
