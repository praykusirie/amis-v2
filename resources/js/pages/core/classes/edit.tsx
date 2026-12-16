import { CheckField } from '@/components/form/check-field';
import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage } from '@/components/form/form-page';
import { Input } from '@/components/ui/input';
import { type BreadcrumbItem, type SchoolClass } from '@/types';
import { useForm } from '@inertiajs/react';

interface Props {
    schoolClass: SchoolClass & { year_group: { id: number; name: string; section: { name: string } } };
}

export default function ClassEdit({ schoolClass }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Classes', href: '/classes' },
        { title: `Edit ${schoolClass.display_name}`, href: `/classes/${schoolClass.id}/edit` },
    ];

    const form = useForm({ stream: schoolClass.stream ?? '', is_active: schoolClass.is_active });
    const { data, setData, errors } = form;

    return (
        <FormPage
            title="Edit class"
            description={schoolClass.display_name}
            breadcrumbs={breadcrumbs}
            errors={errors}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.patch(`/classes/${schoolClass.id}`);
            }}
        >
            <FormField id="year_group_display" label="Year group" helper="Year group cannot be changed.">
                <Input value={`${schoolClass.year_group.section.name} — ${schoolClass.year_group.name}`} disabled className="max-md:h-11" />
            </FormField>
            <FormField id="stream" label="Stream" helper="Leave blank for no stream." error={errors.stream}>
                <Input
                    value={data.stream}
                    onChange={(e) => setData('stream', e.target.value)}
                    maxLength={10}
                    placeholder="e.g. A"
                    className="max-md:h-11"
                />
            </FormField>
            <CheckField id="is_active" label="Active" checked={data.is_active} onChange={(c) => setData('is_active', c)} error={errors.is_active} />
            <FormActions processing={form.processing} submitLabel="Save changes" processingLabel="Saving…" cancelHref="/classes" />
        </FormPage>
    );
}
