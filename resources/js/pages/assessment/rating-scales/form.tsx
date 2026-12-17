import { FormActions } from '@/components/form/form-actions';
import { FormPage, FormSection } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { type BreadcrumbItem, type Section } from '@/types';
import { type RatingScale } from '@/types/assessment';
import { useForm } from '@inertiajs/react';

interface Props {
    sections: Section[];
    from: RatingScale | null;
}

const blank = { label: '', description: '', legend: '' };

export default function RatingScaleForm({ sections, from }: Props) {
    const form = useForm({
        section_id: from ? String(from.section_id) : '',
        name: from?.name ?? '',
        options: from?.options?.map((o) => ({ label: o.label, description: o.description ?? '', legend: o.legend ?? '' })) ?? [blank, blank],
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const title = from ? `New version of ${from.name}` : 'New rating scale';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Rating scales', href: '/assessment/rating-scales' },
        { title, href: '/assessment/rating-scales/create' },
    ];
    const setOption = (i: number, field: keyof typeof blank, value: string) =>
        setData(
            'options',
            data.options.map((o, j) => (j === i ? { ...o, [field]: value } : o)),
        );

    return (
        <FormPage
            title={title}
            description="List the ratings in the order the report card shows them."
            breadcrumbs={breadcrumbs}
            errors={errors}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/assessment/rating-scales');
            }}
        >
            {!from && (
                <>
                    <SelectField
                        id="section_id"
                        label="Section"
                        required
                        placeholder="Select section"
                        value={data.section_id}
                        onChange={(v) => setData('section_id', v)}
                        options={sections.map((s) => ({ value: String(s.id), label: s.name }))}
                        error={errors.section_id}
                    />
                    <TextField
                        id="name"
                        label="Name"
                        required
                        maxLength={50}
                        value={data.name}
                        onChange={(v) => setData('name', v)}
                        error={errors.name}
                    />
                </>
            )}

            <FormSection title="Ratings">
                <InputError message={errors.options} />
                {data.options.map((option, i) => (
                    <div key={i} className="space-y-3 rounded-lg border p-3">
                        <TextField
                            id={`options.${i}.label`}
                            label={`Rating ${i + 1}`}
                            required
                            maxLength={50}
                            value={option.label}
                            onChange={(v) => setOption(i, 'label', v)}
                            error={errors[`options.${i}.label`]}
                        />
                        <TextField
                            id={`options.${i}.description`}
                            label="Description (optional)"
                            maxLength={255}
                            value={option.description}
                            onChange={(v) => setOption(i, 'description', v)}
                            error={errors[`options.${i}.description`]}
                        />
                        <TextField
                            id={`options.${i}.legend`}
                            label="Printed legend (optional)"
                            helper="Shown on the card only, for example 70% – 84%."
                            maxLength={50}
                            value={option.legend}
                            onChange={(v) => setOption(i, 'legend', v)}
                            error={errors[`options.${i}.legend`]}
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            className="max-md:h-11"
                            aria-label={`Remove rating ${option.label || i + 1}`}
                            onClick={() =>
                                setData(
                                    'options',
                                    data.options.filter((_, j) => j !== i),
                                )
                            }
                        >
                            Remove
                        </Button>
                    </div>
                ))}
                <Button type="button" variant="outline" className="max-md:h-11" onClick={() => setData('options', [...data.options, blank])}>
                    Add rating
                </Button>
            </FormSection>

            <FormActions processing={form.processing} submitLabel="Save rating scale" processingLabel="Saving…" sticky />
        </FormPage>
    );
}
