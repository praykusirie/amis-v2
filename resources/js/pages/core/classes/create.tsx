import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { Input } from '@/components/ui/input';
import { type BreadcrumbItem, type YearGroup } from '@/types';
import { useForm } from '@inertiajs/react';

interface Props {
    yearGroups: YearGroup[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Classes', href: '/classes' },
    { title: 'New class', href: '/classes/create' },
];

export default function ClassCreate({ yearGroups }: Props) {
    const form = useForm({ year_group_id: '', stream: '' });
    const { data, setData, errors } = form;

    return (
        <FormPage
            title="New class"
            description="Add a class to a year group."
            breadcrumbs={breadcrumbs}
            errors={errors}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/classes');
            }}
        >
            <SelectField
                id="year_group_id"
                label="Year group"
                required
                placeholder="Select a year group"
                value={data.year_group_id}
                onChange={(v) => setData('year_group_id', v)}
                options={yearGroups.map((yg) => ({ value: String(yg.id), label: `${yg.section?.name} — ${yg.name}` }))}
                error={errors.year_group_id}
            />
            <FormField id="stream" label="Stream" helper="Leave blank for a year group with no stream." error={errors.stream}>
                <Input
                    value={data.stream}
                    onChange={(e) => setData('stream', e.target.value)}
                    maxLength={10}
                    placeholder="e.g. A"
                    className="max-md:h-11"
                />
            </FormField>
            <FormActions processing={form.processing} submitLabel="Add class" processingLabel="Adding…" cancelHref="/classes" />
        </FormPage>
    );
}
