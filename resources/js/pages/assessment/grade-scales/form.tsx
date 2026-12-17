import { FormActions } from '@/components/form/form-actions';
import { FormPage, FormSection } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { type BreadcrumbItem, type Section } from '@/types';
import { type GradeScale } from '@/types/assessment';
import { useForm } from '@inertiajs/react';

interface Props {
    sections: Section[];
    from: GradeScale | null;
}

const blank = { label: '', min_score: '', descriptor: '' };

export default function GradeScaleForm({ sections, from }: Props) {
    const form = useForm({
        section_id: from ? String(from.section_id) : '',
        name: from?.name ?? '',
        bands: from?.bands?.map((b) => ({ label: b.label, min_score: String(Number(b.min_score)), descriptor: b.descriptor ?? '' })) ?? [blank],
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const title = from ? `New version of ${from.name}` : 'New grade scale';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Grade scales', href: '/assessment/grade-scales' },
        { title, href: '/assessment/grade-scales/create' },
    ];
    const setBand = (i: number, field: keyof typeof blank, value: string) =>
        setData(
            'bands',
            data.bands.map((b, j) => (j === i ? { ...b, [field]: value } : b)),
        );

    return (
        <FormPage
            title={title}
            description="Enter the lowest score for each grade. One grade must start at 0."
            breadcrumbs={breadcrumbs}
            errors={errors}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/assessment/grade-scales');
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

            <FormSection title="Grades">
                <InputError message={errors.bands} />
                {data.bands.map((band, i) => (
                    <div key={i} className="grid items-start gap-3 sm:grid-cols-[6rem_8rem_1fr_auto]">
                        <TextField
                            id={`bands.${i}.label`}
                            label="Grade"
                            required
                            maxLength={5}
                            value={band.label}
                            onChange={(v) => setBand(i, 'label', v)}
                            error={errors[`bands.${i}.label`]}
                        />
                        <TextField
                            id={`bands.${i}.min_score`}
                            label="Lowest score"
                            required
                            type="number"
                            value={band.min_score}
                            onChange={(v) => setBand(i, 'min_score', v)}
                            error={errors[`bands.${i}.min_score`]}
                        />
                        <TextField
                            id={`bands.${i}.descriptor`}
                            label="Description (optional)"
                            maxLength={100}
                            value={band.descriptor}
                            onChange={(v) => setBand(i, 'descriptor', v)}
                            error={errors[`bands.${i}.descriptor`]}
                        />
                        <Button
                            type="button"
                            variant="ghost"
                            className="max-md:h-11 sm:mt-6"
                            aria-label={`Remove grade ${band.label || i + 1}`}
                            onClick={() =>
                                setData(
                                    'bands',
                                    data.bands.filter((_, j) => j !== i),
                                )
                            }
                        >
                            Remove
                        </Button>
                    </div>
                ))}
                <Button type="button" variant="outline" className="max-md:h-11" onClick={() => setData('bands', [...data.bands, blank])}>
                    Add grade
                </Button>
            </FormSection>

            <FormActions processing={form.processing} submitLabel="Save grade scale" processingLabel="Saving…" sticky />
        </FormPage>
    );
}
