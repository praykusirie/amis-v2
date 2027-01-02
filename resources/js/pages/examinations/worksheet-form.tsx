import { FormActions } from '@/components/form/form-actions';
import { FormPage } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { type BreadcrumbItem } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { isOverSize, PaperFields, type PaperLimits } from './paper-fields';

interface Props {
    pairs: { key: string; class_id: number; subject_id: number; label: string }[];
    limits: PaperLimits;
    too_large: boolean;
}

const LABELS = { class_id: 'Class and subject', title: 'Title', copies_required: 'Copies', needed_by: 'Needed by', file: 'File' };

export default function WorksheetForm({ pairs, limits, too_large }: Props) {
    const serverErrors = usePage().props.errors as Record<string, string>;
    const form = useForm({
        pair: pairs.length === 1 ? pairs[0].key : '',
        title: '',
        copies_required: '',
        printing_instructions: '',
        needed_by: '',
        file: null as File | null,
    });
    const { data, setData } = form;
    const errors: Record<string, string | undefined> = {
        ...form.errors,
        ...(too_large ? { file: `The file was too big to upload. Use a file of at most ${limits.max_mb} MB.` } : {}),
    };

    return (
        <FormPage
            title="Send a worksheet to print"
            description="It goes straight to the print coordinator. Nobody reviews it, so send exam papers from the Exam papers page."
            breadcrumbs={
                [
                    { title: 'Print worksheets', href: '/exams/worksheets' },
                    { title: 'Send', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
            errors={errors}
            summaryLabels={LABELS}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                const pair = pairs.find((p) => p.key === data.pair);
                form.transform((d) => ({ ...d, class_id: pair?.class_id, subject_id: pair?.subject_id, pair: undefined }));
                form.post('/exams/worksheets', { forceFormData: true, preserveScroll: true });
            }}
        >
            {serverErrors.form && (
                <p role="alert" className="text-destructive text-sm">
                    {serverErrors.form}
                </p>
            )}
            <SelectField
                id="class_id"
                label="Class and subject"
                required
                placeholder={pairs.length === 0 ? 'You have no class and subject' : 'Choose a class and subject'}
                value={data.pair}
                onChange={(v) => setData('pair', v)}
                options={pairs.map((p) => ({ value: p.key, label: p.label }))}
                error={errors.class_id ?? errors.subject_id}
            />
            <PaperFields data={data} set={(v) => setData((d) => ({ ...d, ...v }))} errors={errors} limits={limits} fileLabel="Worksheet" />
            <FormActions
                processing={form.processing}
                submitLabel="Send to print"
                processingLabel="Saving…"
                cancelHref="/exams/worksheets"
                disabledReason={
                    pairs.length === 0 ? 'You have no class and subject.' : isOverSize(data.file, limits) ? 'Choose a smaller file first.' : undefined
                }
            />
        </FormPage>
    );
}
