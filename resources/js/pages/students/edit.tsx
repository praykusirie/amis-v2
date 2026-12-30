import { FormActions } from '@/components/form/form-actions';
import { FormPage, FormSection } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { type BreadcrumbItem, type SchoolClass, type Student } from '@/types';
import { useForm } from '@inertiajs/react';

interface Props {
    student: Student;
    classes: Pick<SchoolClass, 'id' | 'display_name'>[];
}

const GENDERS = [
    { value: 'M', label: 'Male' },
    { value: 'F', label: 'Female' },
];

const LABELS: Record<string, string> = {
    admission_number: 'Admission number',
    first_name: 'First name',
    last_name: 'Last name',
    preferred_name: 'Preferred name',
    date_of_birth: 'Date of birth',
    gender: 'Gender',
    nationality: 'Nationality',
    house: 'House',
};

export default function StudentEdit({ student, classes }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Students', href: '/students' },
        { title: `${student.last_name}, ${student.first_name}`, href: `/students/${student.id}` },
        { title: 'Edit', href: `/students/${student.id}/edit` },
    ];

    const form = useForm({
        admission_number: student.admission_number,
        first_name: student.first_name,
        last_name: student.last_name,
        preferred_name: student.preferred_name ?? '',
        date_of_birth: student.date_of_birth.substring(0, 10),
        gender: student.gender as string,
        nationality: student.nationality,
        house: student.house ?? '',
    });
    const { data, setData, errors } = form;

    const moveForm = useForm({ class_id: String(student.active_enrollment?.class_id ?? '') });

    const moveSection = student.active_enrollment && (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                moveForm.post(`/students/${student.id}/move`);
            }}
            className="mt-8 max-w-2xl space-y-4 border-t pt-6"
        >
            <FormSection title="Move to another class" description={`Current class: ${student.active_enrollment.school_class?.display_name ?? '—'}`}>
                <SelectField
                    id="move_class_id"
                    label="New class"
                    placeholder="Select a class"
                    value={moveForm.data.class_id}
                    onChange={(v) => moveForm.setData('class_id', v)}
                    options={classes.map((c) => ({ value: String(c.id), label: c.display_name }))}
                    error={moveForm.errors.class_id}
                />
            </FormSection>
            <Button
                type="submit"
                variant="outline"
                loading={moveForm.processing}
                loadingText="Moving…"
                disabled={form.isDirty}
                className="max-md:h-11"
            >
                Move student
            </Button>
            {form.isDirty && <p className="text-muted-foreground text-sm">Save or discard your changes above before moving the student.</p>}
        </form>
    );

    return (
        <FormPage
            layout="sections"
            title={`Edit ${student.last_name}, ${student.first_name}`}
            breadcrumbs={breadcrumbs}
            errors={errors}
            summaryLabels={LABELS}
            dirty={form.isDirty}
            processing={form.processing || moveForm.processing}
            after={moveSection}
            onSubmit={(e) => {
                e.preventDefault();
                form.patch(`/students/${student.id}`);
            }}
        >
            <FormSection title="Student details">
                <TextField
                    id="admission_number"
                    label="Admission number"
                    required
                    value={data.admission_number}
                    onChange={(v) => setData('admission_number', v)}
                    error={errors.admission_number}
                />
                <div className="grid gap-4 sm:grid-cols-2">
                    <TextField
                        id="first_name"
                        label="First name"
                        required
                        value={data.first_name}
                        onChange={(v) => setData('first_name', v)}
                        error={errors.first_name}
                    />
                    <TextField
                        id="last_name"
                        label="Last name"
                        required
                        value={data.last_name}
                        onChange={(v) => setData('last_name', v)}
                        error={errors.last_name}
                    />
                </div>
                <TextField
                    id="preferred_name"
                    label="Preferred name"
                    helper="Optional."
                    value={data.preferred_name}
                    onChange={(v) => setData('preferred_name', v)}
                    error={errors.preferred_name}
                />
                <TextField
                    id="date_of_birth"
                    label="Date of birth"
                    type="date"
                    required
                    value={data.date_of_birth}
                    onChange={(v) => setData('date_of_birth', v)}
                    error={errors.date_of_birth}
                />
                <SelectField
                    id="gender"
                    label="Gender"
                    placeholder="Select gender"
                    value={data.gender}
                    onChange={(v) => setData('gender', v)}
                    options={GENDERS}
                    error={errors.gender}
                />
                <TextField
                    id="nationality"
                    label="Nationality"
                    required
                    value={data.nationality}
                    onChange={(v) => setData('nationality', v)}
                    error={errors.nationality}
                />
                <TextField
                    id="house"
                    label="House"
                    helper="Optional."
                    value={data.house}
                    onChange={(v) => setData('house', v)}
                    error={errors.house}
                />
            </FormSection>

            <InputError message={(errors as Record<string, string | undefined>).student} />

            <FormActions
                sticky
                processing={form.processing}
                submitLabel="Save changes"
                processingLabel="Saving…"
                cancelHref={`/students/${student.id}`}
            />
        </FormPage>
    );
}
