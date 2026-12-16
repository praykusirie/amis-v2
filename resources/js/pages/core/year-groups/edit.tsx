import { CheckField } from '@/components/form/check-field';
import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage } from '@/components/form/form-page';
import { Input } from '@/components/ui/input';
import { type BreadcrumbItem, type YearGroup } from '@/types';
import { useForm } from '@inertiajs/react';

interface Props {
    yearGroup: YearGroup & { section: { id: number; name: string } };
}

export default function YearGroupEdit({ yearGroup }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Year groups', href: '/year-groups' },
        { title: `Edit ${yearGroup.name}`, href: `/year-groups/${yearGroup.id}/edit` },
    ];

    const form = useForm({
        name: yearGroup.name,
        separate_stream: yearGroup.separate_stream,
        sort_order: yearGroup.sort_order,
        is_active: yearGroup.is_active,
    });
    const { data, setData, errors } = form;

    return (
        <FormPage
            title="Edit year group"
            description={yearGroup.name}
            breadcrumbs={breadcrumbs}
            errors={errors}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.patch(`/year-groups/${yearGroup.id}`);
            }}
        >
            <FormField id="section_display" label="Section" helper="Section cannot be changed.">
                <Input value={yearGroup.section.name} disabled className="max-md:h-11" />
            </FormField>
            <FormField id="name" label="Name" required error={errors.name}>
                <Input value={data.name} onChange={(e) => setData('name', e.target.value)} required maxLength={50} className="max-md:h-11" />
            </FormField>
            <CheckField
                id="separate_stream"
                label='Separate stream label (e.g. "Senior A")'
                checked={data.separate_stream}
                onChange={(c) => setData('separate_stream', c)}
                error={errors.separate_stream}
            />
            <FormField
                id="sort_order"
                label="Sort order"
                helper="Year groups are listed from the lowest number to the highest."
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
            <FormActions processing={form.processing} submitLabel="Save changes" processingLabel="Saving…" cancelHref="/year-groups" />
        </FormPage>
    );
}
