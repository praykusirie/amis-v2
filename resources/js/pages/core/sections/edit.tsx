import { CheckField } from '@/components/form/check-field';
import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage } from '@/components/form/form-page';
import { Input } from '@/components/ui/input';
import { type BreadcrumbItem, type Section } from '@/types';
import { useForm } from '@inertiajs/react';

interface Props {
    section: Section;
}

export default function SectionEdit({ section }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Sections', href: '/sections' },
        { title: `Edit ${section.name}`, href: `/sections/${section.id}/edit` },
    ];

    const form = useForm({ name: section.name, sort_order: section.sort_order, is_active: section.is_active });
    const { data, setData, errors } = form;

    return (
        <FormPage
            title="Edit section"
            description={section.name}
            breadcrumbs={breadcrumbs}
            errors={errors}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.patch(route('sections.update', section.id));
            }}
        >
            <FormField id="code_display" label="Code" helper="Code cannot be changed.">
                <Input value={section.code} disabled className="max-md:h-11" />
            </FormField>
            <FormField id="name" label="Name" required error={errors.name}>
                <Input value={data.name} onChange={(e) => setData('name', e.target.value)} required maxLength={100} className="max-md:h-11" />
            </FormField>
            <FormField
                id="sort_order"
                label="Sort order"
                helper="Sections are listed from the lowest number to the highest."
                error={errors.sort_order}
            >
                <Input
                    type="number"
                    min={0}
                    max={255}
                    value={data.sort_order}
                    onChange={(e) => setData('sort_order', Number(e.target.value))}
                    className="max-md:h-11"
                />
            </FormField>
            <CheckField id="is_active" label="Active" checked={data.is_active} onChange={(c) => setData('is_active', c)} error={errors.is_active} />
            <FormActions processing={form.processing} submitLabel="Save changes" processingLabel="Saving…" cancelHref={route('sections.index')} />
        </FormPage>
    );
}
