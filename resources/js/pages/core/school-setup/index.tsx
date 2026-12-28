import { EmptyState } from '@/components/empty-state';
import { IconTile } from '@/components/icon-tile';
import { PageHeader } from '@/components/page-header';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { type AcademicYear, type BreadcrumbItem, type Section, type Term } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';

type SectionWithCounts = Section & { year_groups_count: number; classes_count: number };

interface Props {
    academicYear: AcademicYear | null;
    sections: SectionWithCounts[];
    terms: Term[];
    currentTerms: { primary: string | null; secondary: string | null };
    canManageSections: boolean;
    canManageClasses: boolean;
    canManageYears: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'School Setup', href: '/school-setup' }];

const initials = (name: string) =>
    name
        .split(/\s+/)
        .map((w) => w[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();

const plural = (n: number, one: string, many: string) => `${n} ${n === 1 ? one : many}`;

export default function SchoolSetupIndex({ academicYear, sections, terms, currentTerms, canManageClasses, canManageYears }: Props) {
    const currentFor = (term: Term) => [
        ...(currentTerms.primary === term.name ? ['Primary'] : []),
        ...(currentTerms.secondary === term.name ? ['Secondary'] : []),
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="School Setup" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="School Setup"
                    description="How the school is organised: sections, year groups, classes and the calendar."
                    action={
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline" className="max-md:h-11">
                                <Link href="/academic-years">Academic years</Link>
                            </Button>
                            {canManageClasses && (
                                <Button asChild className="max-md:h-11">
                                    <Link href="/classes/create">Add class</Link>
                                </Button>
                            )}
                        </div>
                    }
                />

                <Card className="mb-6">
                    <CardContent className="flex flex-wrap items-center gap-x-10 gap-y-4 p-5">
                        <div>
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Academic year</p>
                            <p className="mt-1 text-xl font-bold">{academicYear?.year_label ?? 'Not set'}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Primary</p>
                            <p className="mt-1 text-sm font-medium">{currentTerms.primary ?? 'No term open'}</p>
                        </div>
                        <div>
                            <p className="text-muted-foreground text-xs font-semibold tracking-wide uppercase">Secondary</p>
                            <p className="mt-1 text-sm font-medium">{currentTerms.secondary ?? 'No term open'}</p>
                        </div>
                        {canManageYears && (
                            <Button asChild variant="link" className="ml-auto px-0">
                                <Link href="/academic-years">Change year or term</Link>
                            </Button>
                        )}
                    </CardContent>
                </Card>

                <h2 className="mb-3 text-base font-semibold">Sections</h2>
                {sections.length === 0 ? (
                    <EmptyState title="No sections yet" description="Sections are created during school setup. Ask a super admin to add them." />
                ) : (
                    <div className="mb-8 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {sections.map((s) => (
                            <Link
                                key={s.id}
                                href={`/classes?section_id=${s.id}`}
                                className="focus-visible:ring-ring rounded-xl outline-none focus-visible:ring-2"
                            >
                                <Card className="hover:bg-muted/50 h-full transition-colors">
                                    <CardContent className="flex items-center gap-3 p-4">
                                        <IconTile>{initials(s.name)}</IconTile>
                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-semibold">{s.name}</p>
                                            <p className="text-muted-foreground text-sm">
                                                {plural(s.year_groups_count, 'year group', 'year groups')} ·{' '}
                                                {plural(s.classes_count, 'class', 'classes')}
                                            </p>
                                        </div>
                                        {!s.is_active && <StatusPill variant="inactive">Inactive</StatusPill>}
                                    </CardContent>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}

                <h2 className="mb-3 text-base font-semibold">Terms{academicYear ? ` ${academicYear.year_label}` : ''}</h2>
                {terms.length === 0 ? (
                    <EmptyState
                        icon={CalendarDays}
                        title="No terms yet"
                        description={academicYear ? 'This academic year has no terms.' : 'There is no current academic year.'}
                        action={
                            canManageYears && (
                                <Button asChild>
                                    <Link href="/academic-years">Open academic years</Link>
                                </Button>
                            )
                        }
                    />
                ) : (
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {terms.map((t) => {
                            const levels = currentFor(t);
                            return (
                                <Card key={t.id} className={levels.length ? 'border-primary' : undefined}>
                                    <CardContent className="p-4">
                                        <p className="font-semibold">{t.name}</p>
                                        <p className="text-muted-foreground mt-1 text-sm">
                                            {formatDate(t.start_date)} to {formatDate(t.end_date)}
                                        </p>
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            {levels.length ? (
                                                levels.map((l) => (
                                                    <StatusPill key={l} variant="success">
                                                        Current for {l}
                                                    </StatusPill>
                                                ))
                                            ) : (
                                                <StatusPill variant="inactive">Not current</StatusPill>
                                            )}
                                        </div>
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
