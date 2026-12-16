import { DataTable, type Column } from '@/components/data-table/data-table';
import { RowActions } from '@/components/data-table/row-actions';
import { PageHeader } from '@/components/page-header';
import { PersonCell } from '@/components/person-cell';
import { StatusPill } from '@/components/status-pill';
import { Toolbar } from '@/components/toolbar';
import { Button } from '@/components/ui/button';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { type BreadcrumbItem, type Paginated, type SchoolClass, type Section, type Student } from '@/types';
import { Head, Link } from '@inertiajs/react';

interface Filters {
    search?: string;
    class_id?: string;
    section_id?: string;
    status?: string;
    sort?: string;
    dir?: 'asc' | 'desc';
}

interface Props {
    students: Paginated<Student>;
    sections: Section[];
    classes: Pick<SchoolClass, 'id' | 'display_name'>[];
    filters: Filters;
    canAdd: boolean;
    canEdit: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Students', href: '/students' }];

/** "all" stands for no filter: Radix Select rejects an empty-string item value. */
const ALL = 'all';

export default function StudentsIndex({ students, sections, classes, filters, canAdd, canEdit }: Props) {
    const { busy, visit } = useTableQuery('/students', filters as Record<string, string | undefined>);
    const hasFilters = !!(filters.search || filters.class_id || filters.section_id || filters.status);
    const clear = () => visit({ search: undefined, class_id: undefined, section_id: undefined, status: undefined });
    const pick = (key: 'class_id' | 'section_id' | 'status', value: string, extra: Record<string, undefined> = {}) =>
        visit({ [key]: value === ALL ? undefined : value, ...extra });

    const displayName = (s: Student) => `${s.last_name}, ${s.first_name}`;
    const secondary = (s: Student) => [s.admission_number, s.preferred_name && `“${s.preferred_name}”`].filter(Boolean).join(' · ');
    const className = (s: Student) => s.active_enrollment?.school_class?.display_name ?? '—';
    const status = (s: Student) =>
        s.status === 'active' ? <StatusPill variant="active">Active</StatusPill> : <StatusPill variant="inactive">Left</StatusPill>;

    const columns: Column<Student>[] = [
        {
            id: 'name',
            header: 'Student',
            sortKey: 'name',
            cell: (s) => (
                <Link href={`/students/${s.id}`} className="block rounded-sm hover:underline">
                    <PersonCell name={displayName(s)} secondary={secondary(s)} />
                </Link>
            ),
        },
        { id: 'class', header: 'Class', sortKey: 'class', cell: className },
        { id: 'gender', header: 'Gender', cell: (s) => (s.gender === 'M' ? 'Male' : 'Female') },
        { id: 'enrolled', header: 'Enrolled', sortKey: 'admitted', cell: (s) => formatDate(s.active_enrollment?.starts_on) },
        { id: 'status', header: 'Status', cell: status },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Students" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Students"
                    description="Everyone enrolled at the school, and those who have left."
                    action={
                        canAdd && (
                            <Button asChild className="max-md:h-11">
                                <Link href="/students/create">Add student</Link>
                            </Button>
                        )
                    }
                />

                <Toolbar
                    searchLabel="Search students"
                    searchPlaceholder="Name or admission number"
                    searchValue={filters.search ?? ''}
                    onSearch={(search) => visit({ search: search || undefined })}
                    hasActiveFilters={hasFilters}
                    onClear={clear}
                    resultCount={students.total}
                    resultNoun={students.total === 1 ? 'student' : 'students'}
                >
                    <Select value={filters.section_id ?? ALL} onValueChange={(v) => pick('section_id', v, { class_id: undefined })}>
                        <SelectTrigger className="w-full sm:w-44" aria-label="Filter by section">
                            <SelectValue placeholder="All sections" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>All sections</SelectItem>
                            {sections.map((s) => (
                                <SelectItem key={s.id} value={String(s.id)}>
                                    {s.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={filters.class_id ?? ALL} onValueChange={(v) => pick('class_id', v)}>
                        <SelectTrigger className="w-full sm:w-44" aria-label="Filter by class">
                            <SelectValue placeholder="All classes" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>All classes</SelectItem>
                            {classes.map((c) => (
                                <SelectItem key={c.id} value={String(c.id)}>
                                    {c.display_name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>

                    <Select value={filters.status ?? ALL} onValueChange={(v) => pick('status', v)}>
                        <SelectTrigger className="w-full sm:w-40" aria-label="Filter by status">
                            <SelectValue placeholder="All statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value={ALL}>All statuses</SelectItem>
                            <SelectItem value="active">Active</SelectItem>
                            <SelectItem value="left">Left</SelectItem>
                        </SelectContent>
                    </Select>
                </Toolbar>

                <DataTable
                    caption="Students"
                    columns={columns}
                    rows={students.data}
                    getRowKey={(s) => s.id}
                    busy={busy}
                    sort={{ key: filters.sort ?? 'name', dir: filters.dir ?? 'asc' }}
                    onSort={(sort, dir) => visit({ sort, dir })}
                    pagination={students}
                    noun="students"
                    actions={(s) => (
                        <RowActions
                            label={displayName(s)}
                            actions={[
                                { label: 'View', href: `/students/${s.id}` },
                                ...(canEdit ? [{ label: 'Edit', href: `/students/${s.id}/edit` }] : []),
                            ]}
                        />
                    )}
                    mobileCard={(s) => (
                        <div className="space-y-2">
                            <Link href={`/students/${s.id}`} className="block rounded-sm hover:underline">
                                <PersonCell name={displayName(s)} secondary={secondary(s)} />
                            </Link>
                            <p className="text-muted-foreground text-sm">{className(s)}</p>
                            {status(s)}
                        </div>
                    )}
                    empty={
                        hasFilters
                            ? { title: 'No students match', description: 'Try a different search or clear the filters.', onClearFilters: clear }
                            : {
                                  title: 'No students yet',
                                  description: 'Add the first student, or import a class list.',
                                  action: canAdd ? (
                                      <Button asChild>
                                          <Link href="/students/create">Add student</Link>
                                      </Button>
                                  ) : undefined,
                              }
                    }
                />
            </div>
        </AppLayout>
    );
}
