import { ActionError } from '@/components/action-error';
import InputError from '@/components/input-error';
import { AssignDialog } from '@/components/teaching/assign-dialog';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { MultiSelect, type MultiSelectOption } from '@/components/ui/multi-select';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { buildPairs, pairKey, subjectsForClasses, type PairGroup } from '@/lib/multi-select';
import { type SchoolClass } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { Plus, UserPlus, X } from 'lucide-react';
import { useMemo, useState } from 'react';

export interface AssignByTeacherData {
    classes: SchoolClass[];
    academicYear: { id: number; year_label: string } | null;
    teachers: { id: number; name: string; email: string }[];
    subjects: { id: number; name: string; section_id: number }[];
    /** [teacher id, class id, subject id] for the current year. */
    existing: [number, number, number][];
}

interface Props {
    data: AssignByTeacherData;
}

const emptyGroup = (): PairGroup => ({ classIds: [], subjectIds: [] });

/**
 * One teacher, any number of groups. A group is a set of classes plus a set of subjects taught in all of them, so Maths in 7A and 7B
 * and ICT in 9A and 9B are two groups. All groups feed one list of pairs, saved in one go.
 */
export function AssignByTeacher({ data }: Props) {
    const [open, setOpen] = useState(false);
    const [teacherId, setTeacherId] = useState('');
    const [groups, setGroups] = useState<PairGroup[]>([emptyGroup()]);
    const [removed, setRemoved] = useState<Set<string>>(new Set());
    const [processing, setProcessing] = useState(false);
    const errors = usePage().props.errors as Record<string, string> | undefined;

    const classOptions: MultiSelectOption[] = useMemo(
        () =>
            data.classes.map((c) => ({
                id: c.id,
                label: c.display_name,
                section_id: c.year_group?.section_id,
                group: c.year_group?.section?.name,
            })),
        [data.classes],
    );
    const sectionName = useMemo(() => new Map(classOptions.map((c) => [c.section_id ?? 0, c.group ?? ''])), [classOptions]);
    const subjectOptions: MultiSelectOption[] = useMemo(
        () => data.subjects.map((s) => ({ id: s.id, label: s.name, section_id: s.section_id, group: sectionName.get(s.section_id) || undefined })),
        [data.subjects, sectionName],
    );

    const teacherExisting = useMemo(() => data.existing.filter(([user]) => String(user) === teacherId), [data.existing, teacherId]);
    const existingKeys = useMemo(() => new Set(teacherExisting.map(([, c, s]) => pairKey(c, s))), [teacherExisting]);
    const result = useMemo(
        () => buildPairs(groups, classOptions, subjectOptions, existingKeys, removed),
        [groups, classOptions, subjectOptions, existingKeys, removed],
    );
    const classLabel = (id: number) => classOptions.find((c) => c.id === id)?.label ?? `Class ${id}`;
    const subjectLabel = (id: number) => subjectOptions.find((s) => s.id === id)?.label ?? `Subject ${id}`;

    function update(index: number, patch: Partial<PairGroup>) {
        setGroups((current) =>
            current.map((g, i) => {
                if (i !== index) {
                    return g;
                }
                const next = { ...g, ...patch };
                // Changing the classes can take a chosen subject out of reach (it belongs to another section): drop it.
                const allowed = new Set(subjectsForClasses(subjectOptions, next.classIds, classOptions).map((s) => s.id));

                return { ...next, subjectIds: next.subjectIds.filter((id) => allowed.has(id)) };
            }),
        );
    }

    function reset() {
        setTeacherId('');
        setGroups([emptyGroup()]);
        setRemoved(new Set());
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();
        if (!data.academicYear || result.newCount === 0) {
            return;
        }
        setProcessing(true);
        router.post(
            '/teacher-assignments/bulk',
            {
                user_id: teacherId,
                academic_year_id: data.academicYear.id,
                pairs: result.pairs.filter((p) => !p.exists).map((p) => ({ class_id: p.class_id, subject_id: p.subject_id })),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    reset();
                    setOpen(false);
                },
                onFinish: () => setProcessing(false),
            },
        );
    }

    const bySection = useMemo(() => {
        const map = new Map<number, typeof result.pairs>();
        for (const pair of result.pairs) {
            map.set(pair.section_id, [...(map.get(pair.section_id) ?? []), pair]);
        }

        return [...map.entries()];
    }, [result]);

    return (
        <AssignDialog
            label="Assign by teacher"
            description="Pick a teacher, then add a group for each set of classes that share the same subjects. Everything is saved together."
            icon={UserPlus}
            open={open}
            onOpenChange={setOpen}
            wide
        >
            <form onSubmit={submit} className="space-y-4">
                <ActionError errorKey="assignment" title="Nothing was saved" />

                <div className="space-y-1">
                    <Label htmlFor="abt_teacher">Teacher</Label>
                    <Select
                        value={teacherId}
                        onValueChange={(v) => {
                            setTeacherId(v);
                            setRemoved(new Set());
                        }}
                    >
                        <SelectTrigger id="abt_teacher" className="max-md:h-11">
                            <SelectValue placeholder="Select teacher" />
                        </SelectTrigger>
                        <SelectContent>
                            {data.teachers.map((t) => (
                                <SelectItem key={t.id} value={String(t.id)}>
                                    {t.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors?.user_id} />
                    <p className="text-muted-foreground text-xs">
                        {data.academicYear
                            ? `Saved for ${data.academicYear.year_label}.`
                            : 'There is no current academic year, so nothing can be saved yet.'}
                    </p>
                </div>

                {teacherId && (
                    <div className="bg-muted/40 rounded-lg border p-3 text-sm">
                        <p className="font-medium">Already teaches this year</p>
                        {teacherExisting.length === 0 ? (
                            <p className="text-muted-foreground">Nothing yet in the classes you can see.</p>
                        ) : (
                            <p className="text-muted-foreground">
                                {teacherExisting
                                    .slice(0, 12)
                                    .map(([, c, s]) => `${subjectLabel(s)} in ${classLabel(c)}`)
                                    .join(', ')}
                                {teacherExisting.length > 12 ? ` and ${teacherExisting.length - 12} more` : ''}
                            </p>
                        )}
                    </div>
                )}

                {groups.map((group, index) => (
                    <fieldset key={index} className="space-y-3 rounded-lg border p-3">
                        <div className="flex items-center justify-between">
                            <legend className="text-sm font-medium">Group {index + 1}</legend>
                            {groups.length > 1 && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    className="h-8 px-2"
                                    onClick={() => setGroups((current) => current.filter((_, i) => i !== index))}
                                >
                                    <X aria-hidden /> Remove group
                                </Button>
                            )}
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor={`abt_classes_${index}`}>Classes</Label>
                            <MultiSelect
                                id={`abt_classes_${index}`}
                                label={`Classes, group ${index + 1}`}
                                options={classOptions}
                                value={group.classIds}
                                onChange={(ids) => update(index, { classIds: ids })}
                                placeholder="Select classes"
                                searchPlaceholder="Search classes"
                            />
                        </div>
                        <div className="space-y-1">
                            <Label htmlFor={`abt_subjects_${index}`}>Subjects taught in all of them</Label>
                            <MultiSelect
                                id={`abt_subjects_${index}`}
                                label={`Subjects, group ${index + 1}`}
                                options={subjectsForClasses(subjectOptions, group.classIds, classOptions)}
                                value={group.subjectIds}
                                onChange={(ids) => update(index, { subjectIds: ids })}
                                placeholder="Select subjects"
                                searchPlaceholder="Search subjects"
                            />
                        </div>
                    </fieldset>
                ))}

                <Button type="button" variant="outline" className="max-md:h-11" onClick={() => setGroups((current) => [...current, emptyGroup()])}>
                    <Plus aria-hidden /> Add another group
                </Button>

                <section aria-live="polite" className="space-y-2 rounded-lg border p-3">
                    <h3 className="text-sm font-medium">
                        {result.pairs.length === 0
                            ? 'Nothing to save yet'
                            : `${result.newCount} new ${result.newCount === 1 ? 'assignment' : 'assignments'}${
                                  result.existingCount > 0 ? ` (${result.existingCount} already exist)` : ''
                              } in ${result.sectionCount} ${result.sectionCount === 1 ? 'section' : 'sections'}`}
                    </h3>
                    {result.leftOut > 0 && (
                        <p className="text-muted-foreground text-xs">
                            {result.leftOut} {result.leftOut === 1 ? 'combination was' : 'combinations were'} left out because the subject and the
                            class belong to different sections.
                        </p>
                    )}
                    {bySection.map(([sectionId, pairs]) => (
                        <div key={sectionId}>
                            <p className="text-muted-foreground mb-1 text-xs font-medium tracking-wide uppercase">
                                {sectionName.get(sectionId) || 'Section'}
                            </p>
                            <ul className="flex flex-wrap gap-1.5">
                                {pairs.map((p) => (
                                    <li
                                        key={pairKey(p.class_id, p.subject_id)}
                                        className="bg-muted flex items-center gap-1 rounded-full py-1 pr-1 pl-2.5 text-xs"
                                    >
                                        <span>
                                            {p.subject_label} · {p.class_label}
                                        </span>
                                        {p.exists ? (
                                            <span className="text-muted-foreground pr-1.5">Already assigned, skipped</span>
                                        ) : (
                                            <button
                                                type="button"
                                                aria-label={`Leave out ${p.subject_label} in ${p.class_label}`}
                                                onClick={() => setRemoved((r) => new Set(r).add(pairKey(p.class_id, p.subject_id)))}
                                                className="hover:bg-foreground/10 focus-visible:ring-ring flex size-5 items-center justify-center rounded-full focus-visible:ring-2 focus-visible:outline-hidden"
                                            >
                                                <X aria-hidden className="size-3" />
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        </div>
                    ))}
                    <InputError message={errors?.pairs} />
                </section>

                <Button type="submit" disabled={processing || !teacherId || !data.academicYear || result.newCount === 0} className="max-md:h-11">
                    {processing ? (
                        'Saving…'
                    ) : (
                        <>
                            <UserPlus aria-hidden /> Save {result.newCount > 0 ? `${result.newCount} ` : ''}assignments
                        </>
                    )}
                </Button>
            </form>
        </AssignDialog>
    );
}
