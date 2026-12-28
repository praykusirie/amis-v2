import { FormActions } from '@/components/form/form-actions';
import { FormPage, FormSection } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { type AcademicYear, type BreadcrumbItem, type SchoolClass } from '@/types';
import { useForm } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';

interface Props {
    classes: Pick<SchoolClass, 'id' | 'display_name'>[];
    currentYear: AcademicYear | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Students', href: '/students' },
    { title: 'Add student', href: '/students/create' },
];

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
    class_id: 'Class',
};

export default function StudentCreate({ classes, currentYear }: Props) {
    const form = useForm({
        admission_number: '',
        first_name: '',
        last_name: '',
        preferred_name: '',
        date_of_birth: '',
        gender: '',
        nationality: '',
        house: '',
        class_id: '',
    });
    const { data, setData, errors } = form;

    return (
        <FormPage
            layout="sections"
            title="Add student"
            description="Create the student record and enrol them in a class."
            breadcrumbs={breadcrumbs}
            errors={errors}
            summaryLabels={LABELS}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/students');
            }}
        >
            {!currentYear && (
                <Alert variant="destructive" role="alert">
                    <TriangleAlert className="size-4" aria-hidden />
                    <AlertDescription>No current academic year is set. Set one before enrolling students.</AlertDescription>
                </Alert>
            )}

            <FormSection title="Student">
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

            <FormSection title="Enrolment">
                <SelectField
                    id="class_id"
                    label="Class"
                    required
                    placeholder="Select a class"
                    value={data.class_id}
                    onChange={(v) => setData('class_id', v)}
                    options={classes.map((c) => ({ value: String(c.id), label: c.display_name }))}
                    error={errors.class_id}
                />
            </FormSection>

            <InputError message={(errors as Record<string, string | undefined>).student} />

            <FormActions
                sticky
                processing={form.processing}
                submitLabel="Add student"
                processingLabel="Adding…"
                cancelHref="/students"
                disabledReason={currentYear ? undefined : 'Set a current academic year first.'}
            />
        </FormPage>
    );
}
