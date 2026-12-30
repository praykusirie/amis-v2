import { EmptyState } from '@/components/empty-state';
import { SelectField } from '@/components/form/select-field';
import { PageHeader } from '@/components/page-header';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { useTableFits } from '@/hooks/use-table-fits';
import AppLayout from '@/layouts/app-layout';
import { postMarks } from '@/lib/marks-api';
import { gridHeaderClass, tableBoxClass } from '@/lib/table-fit';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type AbsencePageProps } from '@/types/assessment';
import { Head, router } from '@inertiajs/react';
import { CircleAlert, Lock } from 'lucide-react';
import { useState } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Absences', href: '/assessment/absences' }];

export default function AbsencesIndex(props: AbsencePageProps) {
    return <AbsencesPage key={props.selection.class_id ?? 'none'} {...props} />;
}

function AbsencesPage({ term, classes, sheet, selection }: AbsencePageProps) {
    const [boxRef, fits] = useTableFits();
    const [absent, setAbsent] = useState<Record<string, boolean>>(() =>
        Object.fromEntries((sheet?.students ?? []).flatMap((s) => Object.entries(s.absent).map(([c, v]) => [`${s.id}:${c}`, v]))),
    );
    const [busy, setBusy] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);

    async function toggle(studentId: number, componentId: number) {
        const key = `${studentId}:${componentId}`;
        const next = !absent[key];
        setBusy(key);
        setError(null);
        const out = await postMarks('marks/absence', {
            level_term_id: term?.id,
            class_id: selection.class_id,
            student_id: studentId,
            component_id: componentId,
            absent: next,
        });
        setBusy(null);
        if (out.ok) {
            // The server answers for the whole class row: cells with typed marks stay present.
            setAbsent((a) => ({ ...a, [key]: (out.data.cells[0]?.status as string) === 'absent' }));
        } else {
            setError(out.message);
        }
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Absences" />
            <div className="p-4 md:p-6">
                <PageHeader
                    title="Absences"
                    description="Mark a pupil absent for one assessment. Absent is left out of the average. A typed mark replaces it."
                />

                {classes.length === 0 ? (
                    <EmptyState
                        title="No classes to choose from"
                        description="You are not a homeroom or assistant teacher of a primary class this term."
                    />
                ) : (
                    <div className="mb-4 max-w-sm">
                        <SelectField
                            id="class_id"
                            label="Class"
                            value={String(selection.class_id ?? '')}
                            placeholder="Choose a class"
                            options={classes.map((c) => ({ value: String(c.id), label: c.name }))}
                            onChange={(v) => router.get('/assessment/absences', { class_id: v }, { preserveScroll: true })}
                        />
                    </div>
                )}

                {error && (
                    <Alert variant="destructive" role="alert" className="mb-4">
                        <CircleAlert className="size-4" aria-hidden />
                        <AlertTitle>Not saved</AlertTitle>
                        <AlertDescription>{error}</AlertDescription>
                    </Alert>
                )}

                {sheet && sheet.message && (
                    <Alert className="mb-4">
                        <Lock className="size-4" aria-hidden />
                        <AlertTitle>Note</AlertTitle>
                        <AlertDescription>{sheet.message}</AlertDescription>
                    </Alert>
                )}

                {sheet && sheet.students.length > 0 && (
                    <div ref={boxRef} className={cn('bg-card relative rounded-xl border', tableBoxClass(fits))}>
                        <table className="w-full min-w-max border-collapse text-sm">
                            <thead className={gridHeaderClass(fits)}>
                                <tr className="bg-muted/50">
                                    <th scope="col" className="bg-muted sticky left-0 z-10 min-w-36 px-3 py-2 text-left font-medium">
                                        Student
                                    </th>
                                    {sheet.columns.map((c) => (
                                        <th key={c.id} scope="col" className="px-2 py-2 text-center font-medium">
                                            {c.label}
                                            {!c.open && <span className="text-muted-foreground block text-xs font-normal">Closed</span>}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {sheet.students.map((s) => (
                                    <tr key={s.id} className="border-t">
                                        <th scope="row" className="bg-background sticky left-0 z-10 px-3 py-1 text-left font-normal">
                                            <span className="block">{s.name}</span>
                                            <span className="text-muted-foreground text-xs">{s.admission_number}</span>
                                        </th>
                                        {sheet.columns.map((c) => {
                                            const key = `${s.id}:${c.id}`;
                                            const on = absent[key] ?? false;

                                            return (
                                                <td key={c.id} className="px-1 py-1 text-center">
                                                    <Button
                                                        variant={on ? 'default' : 'outline'}
                                                        className="h-11 min-w-16"
                                                        aria-pressed={on}
                                                        aria-label={`${s.name}, ${c.label}: ${on ? 'absent' : 'present'}`}
                                                        disabled={!sheet.editable || !c.open || busy !== null}
                                                        onClick={() => void toggle(s.id, c.id)}
                                                    >
                                                        {on ? 'ABS' : 'Present'}
                                                    </Button>
                                                </td>
                                            );
                                        })}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
                {classes.length > 0 && !sheet && <EmptyState title="Choose a class" description="Pick a class to see who is absent." />}
                {classes.length > 0 && !term && <EmptyState title="No term yet" description="There is no current primary term." />}
                {sheet && sheet.students.length === 0 && (
                    <EmptyState title="No students" description={sheet.message ?? 'No students are on this class list.'} />
                )}
            </div>
        </AppLayout>
    );
}
