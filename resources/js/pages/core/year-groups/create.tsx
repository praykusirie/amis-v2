import { CheckField } from '@/components/form/check-field';
import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { Input } from '@/components/ui/input';
import { type BreadcrumbItem, type Section } from '@/types';
import { useForm } from '@inertiajs/react';

interface Props {
    sections: Section[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Year groups', href: '/year-groups' },
    { title: 'New year group', href: '/year-groups/create' },
];

export default function YearGroupCreate({ sections }: Props) {
    const form = useForm({ section_id: '', name: '', separate_stream: false, sort_order: 0 });
    const { data, setData, errors } = form;

    return (
        <FormPage
            title="New year group"
            description="Add a year group to a section."
            breadcrumbs={breadcrumbs}
            errors={errors}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/year-groups');
            }}
        >
            <SelectField
                id="section_id"
                label="Section"
                required
                placeholder="Select a section"
                value={data.section_id}
                onChange={(v) => setData('section_id', v)}
                options={sections.map((s) => ({ value: String(s.id), label: s.name }))}
                error={errors.section_id}
            />
            <FormField id="name" label="Name" required error={errors.name}>
                <Input
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    required
                    maxLength={50}
                    placeholder="e.g. Year 7"
                    className="max-md:h-11"
                />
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
            <FormActions processing={form.processing} submitLabel="Add year group" processingLabel="Adding…" cancelHref="/year-groups" />
        </FormPage>
    );
}
