import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage, FormSection } from '@/components/form/form-page';
import { TextField } from '@/components/form/text-field';
import { PlanningText } from '@/components/planning-text';
import { StatusPill } from '@/components/status-pill';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Textarea } from '@/components/ui/textarea';
import { type BreadcrumbItem } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import { Plus, Send, Undo2, X } from 'lucide-react';
import { useState } from 'react';

type Kind = 'objective' | 'success_criteria';
type TextKey =
    'activities_whole' | 'activities_group' | 'activities_individual' | 'resources' | 'evidence' | 'differentiation' | 'homework_extension';

interface Props {
    plan: {
        id: number;
        scheme_row_id: number | null;
        week_no: number;
        day_no: number;
        lesson_no: number;
        class: string;
        subject: string;
        topic: string | null;
        timing_minutes: number | null;
        status: 'draft' | 'submitted';
        version: number;
        objectives: { kind: Kind; text: string }[];
        framework_code_ids: number[];
    } & Record<TextKey, string | null>;
    mine: boolean;
    can_edit: boolean;
    can_reopen: boolean;
    codes: { id: number; code: string; title: string }[];
}

const TEXTS: { key: TextKey; label: string }[] = [
    { key: 'activities_whole', label: 'Whole class activities' },
    { key: 'activities_group', label: 'Group activities' },
    { key: 'activities_individual', label: 'Individual activities' },
    { key: 'resources', label: 'Resources' },
    { key: 'evidence', label: 'Evidence of learning' },
    { key: 'differentiation', label: 'Differentiation' },
    { key: 'homework_extension', label: 'Homework extension' },
];
const KIND_LABEL: Record<Kind, string> = { objective: 'Objectives', success_criteria: 'Success criteria' };
const LABELS = { topic: 'Topic', timing_minutes: 'Minutes', form: 'Lesson plan' };

export default function Lesson({ plan, mine, can_edit, can_reopen, codes }: Props) {
    const serverErrors = usePage().props.errors as Record<string, string>;
    const form = useForm({
        version: plan.version,
        topic: plan.topic ?? '',
        timing_minutes: plan.timing_minutes === null ? '' : String(plan.timing_minutes),
        activities_whole: plan.activities_whole ?? '',
        activities_group: plan.activities_group ?? '',
        activities_individual: plan.activities_individual ?? '',
        resources: plan.resources ?? '',
        evidence: plan.evidence ?? '',
        differentiation: plan.differentiation ?? '',
        homework_extension: plan.homework_extension ?? '',
        objectives: plan.objectives,
        framework_code_ids: plan.framework_code_ids,
    });
    const { data, setData } = form;
    const [moving, setMoving] = useState(false);
    const errors: Record<string, string | undefined> = { ...form.errors, form: serverErrors.form };
    const back = plan.scheme_row_id ? `/planning/rows/${plan.scheme_row_id}/lessons` : '/planning';
    const when = `Week ${plan.week_no}${plan.day_no > 0 ? `, day ${plan.day_no}` : ''}, lesson ${plan.lesson_no}`;
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Schemes of work', href: '/planning' },
        { title: 'Lesson plans', href: back },
        { title: when, href: '#' },
    ];
    const move = (to: 'submit' | 'reopen') =>
        router.post(
            `/planning/lessons/${plan.id}/${to}`,
            {},
            { preserveScroll: true, onStart: () => setMoving(true), onFinish: () => setMoving(false) },
        );

    const setObjective = (index: number, text: string) =>
        setData(
            'objectives',
            data.objectives.map((o, i) => (i === index ? { ...o, text } : o)),
        );

    const header = (
        <p className="text-muted-foreground flex flex-wrap items-center gap-2 text-sm">
            {plan.class}, {plan.subject}, {when}
            <StatusPill variant={plan.status === 'submitted' ? 'success' : 'pending'}>
                {plan.status === 'submitted' ? 'Submitted' : 'Draft'}
            </StatusPill>
            {!mine && <span>Written by a colleague. Read only.</span>}
        </p>
    );

    if (!can_edit) {
        return (
            <FormPage
                title={plan.topic ?? 'Lesson plan'}
                description={undefined}
                breadcrumbs={breadcrumbs}
                errors={errors}
                onSubmit={(e) => e.preventDefault()}
            >
                {header}
                {errors.form && (
                    <p role="alert" className="text-destructive text-sm">
                        {errors.form}
                    </p>
                )}
                {plan.timing_minutes !== null && <p className="text-sm">{plan.timing_minutes} minutes</p>}
                {(['objective', 'success_criteria'] as Kind[]).map((kind) => (
                    <div key={kind} className="space-y-1">
                        <h2 className="text-sm font-semibold">{KIND_LABEL[kind]}</h2>
                        <PlanningText
                            value={
                                plan.objectives
                                    .filter((o) => o.kind === kind)
                                    .map((o) => `- ${o.text}`)
                                    .join('\n') || null
                            }
                        />
                    </div>
                ))}
                {TEXTS.map((t) => (
                    <div key={t.key} className="space-y-1">
                        <h2 className="text-sm font-semibold">{t.label}</h2>
                        <PlanningText value={plan[t.key]} />
                    </div>
                ))}
                {codes.length > 0 && (
                    <p className="text-sm">
                        Framework codes:{' '}
                        {codes
                            .filter((c) => plan.framework_code_ids.includes(c.id))
                            .map((c) => c.code)
                            .join(', ') || '-'}
                    </p>
                )}
                {can_reopen && (
                    <Button variant="outline" className="max-md:h-11" loading={moving} loadingText="Reopening…" onClick={() => move('reopen')}>
                        <Undo2 aria-hidden /> Reopen to edit
                    </Button>
                )}
            </FormPage>
        );
    }

    return (
        <FormPage
            title={plan.topic ?? 'New lesson plan'}
            description={undefined}
            breadcrumbs={breadcrumbs}
            errors={errors}
            summaryLabels={LABELS}
            layout="sections"
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.put(`/planning/lessons/${plan.id}`, { preserveScroll: true });
            }}
        >
            <FormSection title="Basics" description="Optional. Only you see a draft. Submit it to share it with the other teachers and your head.">
                {header}
                {errors.form && (
                    <p role="alert" className="text-destructive text-sm">
                        {errors.form}
                    </p>
                )}
                <TextField
                    id="topic"
                    label="Topic"
                    maxLength={255}
                    value={data.topic}
                    onChange={(v) => setData('topic', v)}
                    error={errors.topic}
                    helper="Needed before you can submit."
                />
                <TextField
                    id="timing_minutes"
                    label="Minutes"
                    type="number"
                    inputMode="numeric"
                    value={data.timing_minutes}
                    onChange={(v) => setData('timing_minutes', v)}
                    error={errors.timing_minutes}
                />
            </FormSection>
            <FormSection title="Objectives and success criteria">
                {(['objective', 'success_criteria'] as Kind[]).map((kind) => (
                    <div key={kind} className="space-y-2">
                        <h3 className="text-sm font-semibold">{KIND_LABEL[kind]}</h3>
                        {data.objectives.map((o, i) =>
                            o.kind !== kind ? null : (
                                <div key={i} className="flex items-start gap-2">
                                    <div className="flex-1">
                                        <TextField
                                            id={`${kind}-${i}`}
                                            label={`${KIND_LABEL[kind]} ${i + 1}`}
                                            maxLength={1000}
                                            value={o.text}
                                            onChange={(v) => setObjective(i, v)}
                                            error={errors[`objectives.${i}.text`]}
                                        />
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="mt-6 max-md:size-11"
                                        aria-label={`Remove ${KIND_LABEL[kind]} ${i + 1}`}
                                        onClick={() =>
                                            setData(
                                                'objectives',
                                                data.objectives.filter((_, j) => j !== i),
                                            )
                                        }
                                    >
                                        <X aria-hidden />
                                    </Button>
                                </div>
                            ),
                        )}
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            className="max-md:h-11"
                            onClick={() => setData('objectives', [...data.objectives, { kind, text: '' }])}
                        >
                            <Plus aria-hidden /> Add {kind === 'objective' ? 'an objective' : 'a success criterion'}
                        </Button>
                    </div>
                ))}
            </FormSection>
            <FormSection title="Activities and resources">
                {TEXTS.slice(0, 4).map((t) => (
                    <FormField
                        key={t.key}
                        id={t.key}
                        label={t.label}
                        helper="Plain text. Start a line with * or - for a bullet. Up to 4000 characters."
                        error={errors[t.key]}
                    >
                        {(c) => <Textarea {...c} rows={4} maxLength={4000} value={data[t.key]} onChange={(e) => setData(t.key, e.target.value)} />}
                    </FormField>
                ))}
            </FormSection>
            <FormSection title="Evidence, differentiation and homework">
                {TEXTS.slice(4).map((t) => (
                    <FormField key={t.key} id={t.key} label={t.label} helper="Plain text. Up to 4000 characters." error={errors[t.key]}>
                        {(c) => <Textarea {...c} rows={4} maxLength={4000} value={data[t.key]} onChange={(e) => setData(t.key, e.target.value)} />}
                    </FormField>
                ))}
            </FormSection>
            {codes.length > 0 && (
                <FormSection title="Framework codes" description="Optional.">
                    <div className="space-y-2">
                        {codes.map((c) => (
                            <label key={c.id} className="flex min-h-11 items-center gap-2 text-sm">
                                <Checkbox
                                    checked={data.framework_code_ids.includes(c.id)}
                                    onCheckedChange={(on) =>
                                        setData(
                                            'framework_code_ids',
                                            on ? [...data.framework_code_ids, c.id] : data.framework_code_ids.filter((x) => x !== c.id),
                                        )
                                    }
                                />
                                {c.code}: {c.title}
                            </label>
                        ))}
                    </div>
                </FormSection>
            )}
            <FormActions processing={form.processing} submitLabel="Save draft" processingLabel="Saving…" cancelHref={back} />
            <Button
                type="button"
                variant="outline"
                className="max-md:h-11"
                loading={moving}
                loadingText="Submitting…"
                disabled={form.isDirty}
                onClick={() => move('submit')}
            >
                <Send aria-hidden /> Submit
            </Button>
            {form.isDirty && <p className="text-muted-foreground text-sm">Save your changes first, then submit.</p>}
        </FormPage>
    );
}
