import { FormActions } from '@/components/form/form-actions';
import { FormPage } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { type BreadcrumbItem } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { type OpenWindow } from './index';
import { isOverSize, PaperFields, type PaperLimits } from './paper-fields';

interface Props {
    windows: OpenWindow[];
    pairs: { key: string; class_id: number; subject_id: number; section_id: number; label: string }[];
    limits: PaperLimits;
    too_large: boolean;
    /** Set when a rejected paper is sent again: its window, class and subject stay as they were. */
    resubmit: {
        uuid: string;
        title: string;
        class: string;
        subject: string;
        copies: number;
        instructions: string | null;
        comment: string | null;
    } | null;
}

const LABELS = {
    window_id: 'Window',
    class_id: 'Class and subject',
    title: 'Title',
    copies_required: 'Copies',
    needed_by: 'Needed by',
    file: 'File',
};

export default function ExamForm({ windows, pairs, limits, too_large, resubmit }: Props) {
    const serverErrors = usePage().props.errors as Record<string, string>;
    const form = useForm({
        window_id: windows.length === 1 ? String(windows[0].id) : '',
        pair: '',
        title: resubmit?.title ?? '',
        copies_required: resubmit ? String(resubmit.copies) : '',
        printing_instructions: resubmit?.instructions ?? '',
        needed_by: '',
        file: null as File | null,
    });
    const { data, setData } = form;
    const window = windows.find((w) => String(w.id) === data.window_id);
    const overSize = isOverSize(data.file, limits);
    const errors: Record<string, string | undefined> = {
        ...form.errors,
        ...(too_large ? { file: `The file was too big to upload. Use a file of at most ${limits.max_mb} MB.` } : {}),
    };

    return (
        <FormPage
            title={resubmit ? 'Send the paper again' : 'Submit an exam paper'}
            description={
                resubmit
                    ? `${resubmit.class}, ${resubmit.subject}. The reviewer checks it again.`
                    : 'The reviewer checks it before it can be printed.'
            }
            breadcrumbs={
                [
                    { title: 'Exam papers', href: '/exams' },
                    { title: 'Submit', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
            errors={errors}
            summaryLabels={LABELS}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                if (resubmit) {
                    form.transform((d) => ({ ...d, window_id: undefined, pair: undefined }));
                    form.post(`/exams/${resubmit.uuid}/resubmit`, { forceFormData: true, preserveScroll: true });
                    return;
                }
                const pair = pairs.find((p) => p.key === data.pair);
                form.transform((d) => ({ ...d, class_id: pair?.class_id, subject_id: pair?.subject_id, pair: undefined }));
                form.post('/exams', { forceFormData: true, preserveScroll: true });
            }}
        >
            {serverErrors.form && (
                <p role="alert" className="text-destructive text-sm">
                    {serverErrors.form}
                </p>
            )}
            {resubmit ? (
                <div className="space-y-2 text-sm">
                    {resubmit.comment && <p className="whitespace-pre-line">Reviewer: {resubmit.comment}</p>}
                    {errors.window_id && (
                        <p role="alert" className="text-destructive">
                            {errors.window_id}
                        </p>
                    )}
                </div>
            ) : (
                <>
                    <SelectField
                        id="window_id"
                        label="Submission window"
                        required
                        placeholder={windows.length === 0 ? 'No window is open for you' : 'Choose a window'}
                        value={data.window_id}
                        onChange={(v) => setData((d) => ({ ...d, window_id: v, pair: '' }))}
                        options={windows.map((w) => ({
                            value: String(w.id),
                            label: `${w.title}, ${w.section}. ${w.only ? 'Late, approved' : w.countdown}`,
                        }))}
                        error={errors.window_id}
                    />
                    <SelectField
                        id="class_id"
                        label="Class and subject"
                        required
                        placeholder={window ? 'Choose a class and subject' : 'Choose a window first'}
                        value={data.pair}
                        onChange={(v) => setData('pair', v)}
                        options={pairs
                            .filter((p) => p.section_id === window?.section_id && (!window?.only || window.only.includes(p.key)))
                            .map((p) => ({ value: p.key, label: p.label }))}
                        error={errors.class_id ?? errors.subject_id}
                    />
                </>
            )}
            <PaperFields data={data} set={(v) => setData((d) => ({ ...d, ...v }))} errors={errors} limits={limits} fileLabel="Exam paper" />
            <FormActions
                processing={form.processing}
                submitLabel="Send for review"
                processingLabel="Saving…"
                cancelHref="/exams"
                disabledReason={
                    !resubmit && windows.length === 0
                        ? 'No submission window is open for your classes.'
                        : overSize
                          ? 'Choose a smaller file first.'
                          : undefined
                }
            />
        </FormPage>
    );
}
