import { FormActions } from '@/components/form/form-actions';
import { FormPage, FormSection } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { type BreadcrumbItem, type Section } from '@/types';
import { type AssessmentScheme, type GradeScale, type RatingScale, type ResultType } from '@/types/assessment';
import { useForm } from '@inertiajs/react';
import { type FormEvent } from 'react';

interface Props {
    scheme: AssessmentScheme | null;
    sections: Section[];
    gradeScales: GradeScale[];
    ratingScales: RatingScale[];
    subjects: { id: number; name: string; section_id: number }[];
}

const blank = { key: '', label: '', group_key: '', weight: '', opens_window: '' };

const slug = (value: string) =>
    value
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 30);

export default function SchemeForm({ scheme, sections, gradeScales, ratingScales, subjects }: Props) {
    const previous = [...(scheme?.versions ?? [])].sort((a, b) => b.version - a.version)[0];
    const form = useForm({
        section_id: scheme ? String(scheme.section_id) : '',
        name: scheme?.name ?? '',
        result_type: (scheme?.result_type ?? '') as ResultType | '',
        grade_scale_id: String(previous?.grade_scale_id ?? ''),
        rating_scale_id: String(previous?.rating_scale_id ?? ''),
        missing_policy: (previous?.missing_policy ?? '') as string,
        components: previous?.components?.length
            ? [...previous.components]
                  .sort((a, b) => a.sort - b.sort)
                  .map((c) => ({
                      key: c.key,
                      label: c.label,
                      group_key: c.group_key ?? '',
                      weight: c.weight ? String(Number(c.weight)) : '',
                      opens_window: c.opens_window ?? '',
                  }))
            : [blank],
        report_subject_ids: [...(previous?.report_subjects ?? [])].sort((a, b) => a.sort - b.sort).map((r) => r.subject_id),
    });
    const { data, setData } = form;
    const errors = form.errors as Record<string, string | undefined>;
    const title = scheme ? `New version of ${scheme.name}` : 'New scheme';
    const url = scheme ? `/assessment/schemes/${scheme.id}/versions` : '/assessment/schemes';
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Assessment schemes', href: '/assessment/schemes' },
        { title, href: scheme ? `${url}/create` : '/assessment/schemes/create' },
    ];

    const ratings = data.result_type === 'ratings_only';
    const weighted = data.result_type === 'weighted_components';
    const inSection = <T extends { section_id: number }>(rows: T[]) => rows.filter((r) => String(r.section_id) === data.section_id);
    const scaleOptions = (rows: (GradeScale | RatingScale)[]) =>
        inSection(rows).map((s) => ({ value: String(s.id), label: `${s.name}, version ${s.version}` }));
    const setRow = (i: number, field: keyof typeof blank, value: string) =>
        setData(
            'components',
            data.components.map((c, j) => (j === i ? { ...c, [field]: value } : c)),
        );
    const chosen = data.report_subject_ids;
    const moveUp = (i: number) => {
        const next = [...chosen];
        [next[i - 1], next[i]] = [next[i], next[i - 1]];
        setData('report_subject_ids', next);
    };

    function submit(e: FormEvent) {
        e.preventDefault();
        // New rows take their key from the name; existing keys never change.
        // Only what the chosen type shows is sent: hidden values would fail on fields nobody can see.
        const used = new Set(data.components.map((c) => c.key).filter(Boolean));
        // New rows take their key from the name, made unique; existing keys never change.
        const newKey = (label: string) => {
            const base = slug(label) || 'component';
            let key = base;
            for (let n = 2; used.has(key); n++) {
                key = `${base.slice(0, 26)}_${n}`;
            }
            used.add(key);

            return key;
        };
        const components = ratings
            ? []
            : data.components.map((c) => ({
                  key: c.key || newKey(c.label),
                  label: c.label,
                  group_key: weighted ? c.group_key : '',
                  weight: weighted ? c.weight : '',
                  opens_window: weighted ? '' : c.opens_window,
              }));
        form.transform((d) => ({ ...d, components, report_subject_ids: ratings ? [] : d.report_subject_ids }));
        form.post(url);
    }

    return (
        <FormPage
            title={title}
            description="Terms already linked keep the version they use."
            breadcrumbs={breadcrumbs}
            errors={errors}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={submit}
        >
            {!scheme && (
                <>
                    <SelectField
                        id="section_id"
                        label="Section"
                        required
                        placeholder="Select section"
                        value={data.section_id}
                        onChange={(v) => setData({ ...data, section_id: v, grade_scale_id: '', rating_scale_id: '', report_subject_ids: [] })}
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
                    <SelectField
                        id="result_type"
                        label="How the result is worked out"
                        required
                        placeholder="Select"
                        value={data.result_type}
                        onChange={(v) => setData('result_type', v as ResultType)}
                        options={[
                            { value: 'weighted_components', label: 'Weighted total' },
                            { value: 'mean_of_available', label: 'Average of entered scores' },
                            { value: 'ratings_only', label: 'Ratings only' },
                        ]}
                        error={errors.result_type}
                    />
                </>
            )}

            {ratings && (
                <SelectField
                    id="rating_scale_id"
                    label="Rating scale"
                    required
                    placeholder="Select scale"
                    value={data.rating_scale_id}
                    onChange={(v) => setData('rating_scale_id', v)}
                    options={scaleOptions(ratingScales)}
                    error={errors.rating_scale_id}
                />
            )}

            {data.result_type !== '' && !ratings && (
                <>
                    <SelectField
                        id="grade_scale_id"
                        label="Grade scale"
                        required
                        placeholder="Select scale"
                        value={data.grade_scale_id}
                        onChange={(v) => setData('grade_scale_id', v)}
                        options={scaleOptions(gradeScales)}
                        error={errors.grade_scale_id}
                    />
                    <SelectField
                        id="missing_policy"
                        label="A missing score"
                        required
                        placeholder="Select"
                        value={data.missing_policy}
                        onChange={(v) => setData('missing_policy', v)}
                        options={[
                            { value: 'zero', label: 'Counts as 0' },
                            { value: 'skip', label: 'Is left out of the result' },
                        ]}
                        error={errors.missing_policy}
                    />

                    <FormSection
                        title="Components"
                        description={weighted ? 'Weights add up to 100. Components in one group share the group weight, counted once.' : undefined}
                    >
                        <InputError message={errors.components} />
                        {data.components.map((c, i) => (
                            <div key={i} className="space-y-3 rounded-lg border p-3">
                                <TextField
                                    id={`components.${i}.label`}
                                    label="Component name"
                                    required
                                    maxLength={50}
                                    value={c.label}
                                    onChange={(v) => setRow(i, 'label', v)}
                                    error={errors[`components.${i}.label`] ?? errors[`components.${i}.key`]}
                                />
                                {weighted ? (
                                    <div className="grid items-start gap-3 sm:grid-cols-2">
                                        <TextField
                                            id={`components.${i}.weight`}
                                            label="Weight (%)"
                                            required
                                            type="number"
                                            value={c.weight}
                                            onChange={(v) => setRow(i, 'weight', v)}
                                            error={errors[`components.${i}.weight`]}
                                        />
                                        <TextField
                                            id={`components.${i}.group_key`}
                                            label="Group (optional)"
                                            helper="Scores in a group are averaged first, for example classwork."
                                            maxLength={30}
                                            value={c.group_key}
                                            onChange={(v) => setRow(i, 'group_key', v.toLowerCase().replace(/[^a-z0-9_]/g, '_'))}
                                            error={errors[`components.${i}.group_key`]}
                                        />
                                    </div>
                                ) : (
                                    <SelectField
                                        id={`components.${i}.opens_window`}
                                        label="Opens with assessment"
                                        placeholder="Select"
                                        clearLabel="Any time"
                                        value={c.opens_window}
                                        onChange={(v) => setRow(i, 'opens_window', v)}
                                        options={[
                                            { value: 'monthly', label: 'Monthly' },
                                            { value: 'midterm', label: 'Mid-term' },
                                            { value: 'endterm', label: 'End of term' },
                                        ]}
                                        error={errors[`components.${i}.opens_window`]}
                                    />
                                )}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="max-md:h-11"
                                    aria-label={`Remove component ${c.label || i + 1}`}
                                    onClick={() =>
                                        setData(
                                            'components',
                                            data.components.filter((_, j) => j !== i),
                                        )
                                    }
                                >
                                    Remove
                                </Button>
                            </div>
                        ))}
                        <Button
                            type="button"
                            variant="outline"
                            className="max-md:h-11"
                            onClick={() => setData('components', [...data.components, blank])}
                        >
                            Add component
                        </Button>
                    </FormSection>

                    <FormSection title="Report subjects" description="Optional. The subjects printed on the report card, in this order.">
                        <InputError message={errors.report_subject_ids} />
                        <ol className="space-y-2">
                            {chosen.map((id, i) => {
                                const name = subjects.find((s) => s.id === id)?.name ?? 'Inactive subject';

                                return (
                                    <li key={id} className="flex flex-wrap items-center gap-2">
                                        <span className="min-w-0 flex-1">
                                            {i + 1}. {name}
                                        </span>
                                        {i > 0 && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                className="max-md:h-11"
                                                aria-label={`Move ${name} up`}
                                                onClick={() => moveUp(i)}
                                            >
                                                Up
                                            </Button>
                                        )}
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            className="max-md:h-11"
                                            aria-label={`Remove ${name}`}
                                            onClick={() =>
                                                setData(
                                                    'report_subject_ids',
                                                    chosen.filter((x) => x !== id),
                                                )
                                            }
                                        >
                                            Remove
                                        </Button>
                                    </li>
                                );
                            })}
                        </ol>
                        <SelectField
                            id="add_subject"
                            label="Add a subject"
                            placeholder="Select subject"
                            value=""
                            onChange={(v) => v && setData('report_subject_ids', [...chosen, Number(v)])}
                            options={inSection(subjects)
                                .filter((s) => !chosen.includes(s.id))
                                .map((s) => ({ value: String(s.id), label: s.name }))}
                        />
                    </FormSection>
                </>
            )}

            <FormActions processing={form.processing} submitLabel="Save scheme" processingLabel="Saving…" sticky />
        </FormPage>
    );
}
