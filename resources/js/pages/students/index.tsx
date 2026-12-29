import { DataTable, type Column } from '@/components/data-table/data-table';
import { IconRowActions } from '@/components/data-table/icon-row-actions';
import { FilterPopover } from '@/components/filter-popover';
import { ImportButton } from '@/components/imports/import-dialog';
import { ListCard } from '@/components/list-card';
import { PageHeader } from '@/components/page-header';
import { PaginationBar } from '@/components/pagination-bar';
import { PersonCell } from '@/components/person-cell';
import { QuickChips } from '@/components/quick-chips';
import { SavedViewsMenu, type SavedView } from '@/components/saved-views-menu';
import { StatCard } from '@/components/stat-card';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { ViewToggle, type ListView } from '@/components/view-toggle';
import { useTableQuery } from '@/hooks/use-table-query';
import AppLayout from '@/layouts/app-layout';
import { formatDate } from '@/lib/dates';
import { type BreadcrumbItem, type Paginated, type SchoolClass, type Section, type Student } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { CirclePlus, Eye, GraduationCap, Pencil, Search, UserCheck, UserMinus } from 'lucide-react';
import { useEffect, useState } from 'react';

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
    counts: { all: number; active: number; left: number };
    canAdd: boolean;
    canEdit: boolean;
    canImport: boolean;
    savedViews: SavedView[];
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Students', href: '/students' }];

/** "all" stands for no filter: Radix Select rejects an empty-string item value. */
const ALL = 'all';

export default function StudentsIndex({ students, sections, classes, filters, counts, canAdd, canEdit, canImport, savedViews }: Props) {
    const importClasses = classes.map((c) => ({ id: c.id, name: c.display_name }));
    const { busy, visit } = useTableQuery('/students', filters as Record<string, string | undefined>);
    const [search, setSearch] = useState(filters.search ?? '');
    const [view, setView] = useState<ListView>('table');
    const [draftSection, setDraftSection] = useState(filters.section_id ?? ALL);
    const [draftClass, setDraftClass] = useState(filters.class_id ?? ALL);
    const activeFilters = (filters.section_id ? 1 : 0) + (filters.class_id ? 1 : 0) + (filters.status ? 1 : 0) + (filters.search ? 1 : 0);

    // Debounced search lives in the URL, so refresh and back/forward keep it.
    useEffect(() => {
        if (search === (filters.search ?? '')) return;
        const t = setTimeout(() => visit({ search: search || undefined }), 350);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps -- react to typing only
    }, [search]);
    useEffect(() => setSearch(filters.search ?? ''), [filters.search]);
    useEffect(() => {
        setDraftSection(filters.section_id ?? ALL);
        setDraftClass(filters.class_id ?? ALL);
    }, [filters.section_id, filters.class_id]);

    const clear = () => {
        setSearch('');
        visit({ search: undefined, class_id: undefined, section_id: undefined, status: undefined });
    };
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
                    <PersonCell name={displayName(s)} secondary={secondary(s)} photo={{ kind: 'student', id: s.id, has: !!s.photo_path }} />
                </Link>
            ),
        },
        { id: 'class', header: 'Class', sortKey: 'class', cell: className },
        { id: 'gender', header: 'Gender', cell: (s) => (s.gender === 'M' ? 'Male' : 'Female') },
        { id: 'enrolled', header: 'Enrolled', sortKey: 'admitted', cell: (s) => formatDate(s.active_enrollment?.starts_on) },
        { id: 'status', header: 'Status', cell: status },
    ];

    const empty = activeFilters
        ? { title: 'No students match', description: 'Try a different search or clear the filters.', onClearFilters: clear }
        : {
              title: canAdd || canImport ? 'No students yet' : 'No students to show',
              description:
                  canAdd || canImport
                      ? 'Add the first student, or import a class list.'
                      : 'You see the pupils of the classes you teach or lead. Ask the head of your section if a class is missing here.',
              action: canAdd ? (
                  <Button asChild>
                      <Link href="/students/create">
                          <CirclePlus aria-hidden /> Add student
                      </Link>
                  </Button>
              ) : undefined,
          };

    const rowActions = (s: Student) => (
        <IconRowActions
            label={displayName(s)}
            actions={[
                { label: 'View profile', icon: Eye, href: `/students/${s.id}`, primary: true },
                ...(canEdit ? [{ label: 'Edit', icon: Pencil, href: `/students/${s.id}/edit`, primary: true }] : []),
            ]}
        />
    );

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Students" />

            <div className="px-4 py-6 sm:px-6">
                <PageHeader
                    title="Students"
                    description="Everyone enrolled at the school, and those who have left."
                    action={
                        (canAdd || canImport) && (
                            <div className="flex flex-wrap gap-2">
                                {canImport && <ImportButton kind="students" classes={importClasses} />}
                                {canAdd && (
                                    <Button asChild className="max-md:h-11">
                                        <Link href="/students/create">
                                            <CirclePlus aria-hidden /> Add student
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        )
                    }
                />

                <div className="mb-6 grid gap-4 sm:grid-cols-3">
                    <StatCard
                        label="Students"
                        value={counts.all}
                        icon={GraduationCap}
                        tone="brand"
                        hint={activeFilters > 0 && !filters.status ? 'Matching your filters' : 'In every class you can see'}
                    />
                    <StatCard label="Active" value={counts.active} icon={UserCheck} tone="success" hint="Currently enrolled" />
                    <StatCard label="Left school" value={counts.left} icon={UserMinus} tone="warning" hint="Kept for history" />
                </div>

                <ListCard
                    toolbar={
                        <div className="flex flex-wrap items-center gap-2">
                            <div className="relative min-w-52 flex-1 sm:max-w-sm">
                                <Search
                                    className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2"
                                    aria-hidden
                                />
                                <Input
                                    type="search"
                                    aria-label="Search students"
                                    placeholder="Name or admission number"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="pl-9 max-md:h-11"
                                />
                            </div>
                            <FilterPopover
                                activeCount={(filters.section_id ? 1 : 0) + (filters.class_id ? 1 : 0)}
                                matchText={`${students.total} ${students.total === 1 ? 'student matches' : 'students match'}`}
                                onReset={() => {
                                    setDraftSection(ALL);
                                    setDraftClass(ALL);
                                }}
                                onApply={() =>
                                    visit({
                                        section_id: draftSection === ALL ? undefined : draftSection,
                                        class_id: draftClass === ALL ? undefined : draftClass,
                                    })
                                }
                            >
                                <div className="space-y-2">
                                    <Label>Section</Label>
                                    <Select
                                        value={draftSection}
                                        onValueChange={(v) => {
                                            setDraftSection(v);
                                            setDraftClass(ALL);
                                        }}
                                    >
                                        <SelectTrigger className="w-full" aria-label="Filter by section">
                                            <SelectValue placeholder="All sections" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value={ALL}>All sections</SelectItem>
                                            {sections.map((sec) => (
                                                <SelectItem key={sec.id} value={String(sec.id)}>
                                                    {sec.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="space-y-2">
                                    <Label>Class</Label>
                                    <Select value={draftClass} onValueChange={setDraftClass}>
                                        <SelectTrigger className="w-full" aria-label="Filter by class">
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
                                </div>
                            </FilterPopover>
                            <SavedViewsMenu
                                page="students"
                                views={savedViews}
                                current={
                                    Object.fromEntries(Object.entries(filters).filter(([, v]) => typeof v === 'string' && v !== '')) as Record<
                                        string,
                                        string
                                    >
                                }
                                onApply={(f) =>
                                    visit({
                                        search: f.search,
                                        section_id: f.section_id,
                                        class_id: f.class_id,
                                        status: f.status,
                                        sort: f.sort,
                                        dir: f.dir,
                                    })
                                }
                            />
                            <div className="ml-auto">
                                <ViewToggle value={view} onChange={setView} />
                            </div>
                        </div>
                    }
                    chips={
                        <div className="flex flex-wrap items-center gap-3">
                            <QuickChips
                                value={filters.status ?? 'all'}
                                onChange={(key) => pick('status', key === 'all' ? ALL : key)}
                                chips={[
                                    { key: 'all', label: 'All', count: counts.all },
                                    { key: 'active', label: 'Active', count: counts.active },
                                    { key: 'left', label: 'Left', count: counts.left },
                                ]}
                            />
                            {activeFilters > 0 && (
                                <Button variant="link" className="ml-auto px-0" onClick={clear}>
                                    Clear all
                                </Button>
                            )}
                        </div>
                    }
                >
                    {view === 'table' ? (
                        <DataTable
                            flush
                            caption="Students"
                            columns={columns}
                            rows={students.data}
                            getRowKey={(s) => s.id}
                            busy={busy}
                            sort={{ key: filters.sort ?? 'name', dir: filters.dir ?? 'asc' }}
                            onSort={(sort, dir) => visit({ sort, dir })}
                            pagination={students}
                            noun="students"
                            actions={rowActions}
                            mobileCard={(s) => (
                                <div className="space-y-2">
                                    <Link href={`/students/${s.id}`} className="block rounded-sm hover:underline">
                                        <PersonCell
                                            name={displayName(s)}
                                            secondary={secondary(s)}
                                            photo={{ kind: 'student', id: s.id, has: !!s.photo_path }}
                                        />
                                    </Link>
                                    <p className="text-muted-foreground text-sm">{className(s)}</p>
                                    {status(s)}
                                </div>
                            )}
                            empty={empty}
                        />
                    ) : (
                        <ul className="grid gap-4 border-t p-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4" aria-label="Students">
                            {students.data.map((s) => (
                                <li key={s.id}>
                                    <Card>
                                        <CardContent className="space-y-3 p-4">
                                            <div className="flex items-center justify-between gap-2">
                                                <span className="text-muted-foreground text-xs">{s.admission_number}</span>
                                                {status(s)}
                                            </div>
                                            <Link href={`/students/${s.id}`} className="block rounded-sm hover:underline">
                                                <PersonCell
                                                    name={displayName(s)}
                                                    secondary={`${className(s)} · ${s.gender === 'M' ? 'Male' : 'Female'}`}
                                                    photo={{ kind: 'student', id: s.id, has: !!s.photo_path }}
                                                />
                                            </Link>
                                            <div className="border-t border-dashed pt-3">{rowActions(s)}</div>
                                        </CardContent>
                                    </Card>
                                </li>
                            ))}
                        </ul>
                    )}
                    {view === 'cards' && (
                        <div className="border-t px-5 pb-4">
                            <PaginationBar page={students} noun="students" />
                        </div>
                    )}
                </ListCard>
            </div>
        </AppLayout>
    );
}
