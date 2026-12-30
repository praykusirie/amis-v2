import { FileField, type ExistingFile } from '@/components/form/file-field';
import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import { Textarea } from '@/components/ui/textarea';
import { type BreadcrumbItem } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';

interface Limits {
    per_file_mb: string;
    per_post_mb: string;
    max_files: number;
    types: string;
    text: string;
}

interface Props {
    post: {
        uuid: string;
        kind: 'homework' | 'worksheet';
        title: string;
        instructions: string;
        due_date: string;
        version: number;
        label: string;
        attachments: ExistingFile[];
    } | null;
    pairs: { key: string; class_id: number; subject_id: number; label: string }[];
    limits: Limits;
    too_large: boolean;
}

const LABELS = { class_id: 'Class and subject', title: 'Title', due_date: 'Due date', files: 'Files', form: 'Post' };

export default function HomeworkForm({ post, pairs, limits, too_large }: Props) {
    const editing = post !== null;
    const serverErrors = usePage().props.errors as Record<string, string>;
    const form = useForm({
        _method: editing ? 'put' : 'post',
        pair: '',
        kind: post?.kind ?? 'homework',
        title: post?.title ?? '',
        instructions: post?.instructions ?? '',
        due_date: post?.due_date ?? '',
        version: post?.version ?? 0,
        files: [] as File[],
        detach: [] as string[],
    });
    const { data, setData } = form;
    const errors: Record<string, string | undefined> = {
        ...form.errors,
        ...(too_large ? { files: `${limits.text} The files were too big to upload.` } : {}),
    };
    const fileError = errors.files ?? Object.entries(errors).find(([k]) => k.startsWith('files.'))?.[1];
    const [kept, setKept] = useState<ExistingFile[]>(post?.attachments ?? []);
    const today = new Date().toISOString().slice(0, 10);
    const total = data.files.reduce((n, f) => n + f.size, 0);
    const overPost = total > Number(limits.per_post_mb) * 1048576;
    const overFile = data.files.some((f) => f.size > Number(limits.per_file_mb) * 1048576);

    const submit = () => {
        const pair = pairs.find((p) => p.key === data.pair);
        form.transform((d) => ({
            ...d,
            class_id: pair?.class_id,
            subject_id: pair?.subject_id,
            pair: undefined,
            version: editing ? d.version : undefined,
        }));
        form.post(editing ? `/homework/${post.uuid}` : '/homework', { forceFormData: true, preserveScroll: true });
    };

    return (
        <FormPage
            title={editing ? 'Edit post' : 'New homework or worksheet'}
            description={editing ? post.label : 'Choose the class and subject, add instructions and files.'}
            breadcrumbs={
                [
                    { title: 'Homework', href: '/homework' },
                    { title: editing ? 'Edit' : 'New post', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
            errors={errors}
            summaryLabels={LABELS}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                submit();
            }}
        >
            <p className="text-muted-foreground text-sm">Parents will see this once the parent portal opens for your class.</p>
            {serverErrors.form && (
                <p role="alert" className="text-destructive text-sm">
                    {serverErrors.form}
                </p>
            )}
            {!editing && (
                <SelectField
                    id="class_id"
                    label="Class and subject"
                    required
                    placeholder="Choose a class and subject"
                    value={data.pair}
                    onChange={(v) => setData('pair', v)}
                    options={pairs.map((p) => ({ value: p.key, label: p.label }))}
                    error={errors.class_id ?? errors.subject_id}
                />
            )}
            <SelectField
                id="kind"
                label="Type"
                required
                placeholder="Choose a type"
                value={data.kind}
                onChange={(v) => setData('kind', v as 'homework' | 'worksheet')}
                options={[
                    { value: 'homework', label: 'Homework (needs a due date)' },
                    { value: 'worksheet', label: 'Worksheet (due date is optional)' },
                ]}
                error={errors.kind}
            />
            <TextField
                id="title"
                label="Title"
                required
                maxLength={200}
                value={data.title}
                onChange={(v) => setData('title', v)}
                error={errors.title}
            />
            <FormField
                id="instructions"
                label="Instructions"
                helper="Plain text. Start a line with * or - for a bullet. Up to 4000 characters."
                error={errors.instructions}
            >
                {(c) => (
                    <Textarea {...c} rows={5} maxLength={4000} value={data.instructions} onChange={(e) => setData('instructions', e.target.value)} />
                )}
            </FormField>
            <TextField
                id="due_date"
                label="Due date"
                type="date"
                required={data.kind === 'homework'}
                value={data.due_date}
                onChange={(v) => setData('due_date', v)}
                error={errors.due_date}
                helper={data.due_date !== '' && data.due_date < today ? 'This date is in the past. You can still post it.' : undefined}
            />
            {data.due_date !== '' && data.due_date < today && (
                <p className="text-muted-foreground flex items-center gap-1.5 text-sm">
                    <TriangleAlert className="size-4" aria-hidden /> Past due dates are allowed, parents will see it as overdue.
                </p>
            )}
            <FileField
                id="files"
                label="Files"
                files={data.files}
                onChange={(f) => setData('files', f)}
                existing={kept}
                onRemoveExisting={(uuid) => {
                    setKept(kept.filter((k) => k.uuid !== uuid));
                    setData('detach', [...data.detach, uuid]);
                }}
                maxFiles={limits.max_files}
                limitsText={limits.text}
                typesText={limits.types}
                accept=".pdf,.docx,.xlsx,.pptx,.jpg,.jpeg,.png"
                error={
                    fileError ??
                    (overFile
                        ? `A file is larger than ${limits.per_file_mb} MB.`
                        : overPost
                          ? `The files together are larger than ${limits.per_post_mb} MB.`
                          : undefined)
                }
            />
            <FormActions
                processing={form.processing}
                submitLabel={editing ? 'Save changes' : 'Post'}
                processingLabel={editing ? 'Saving…' : 'Posting…'}
                cancelHref={editing ? `/homework/${post.uuid}` : '/homework'}
                disabledReason={
                    overFile || overPost
                        ? 'Remove or shrink a file first.'
                        : !editing && data.pair === ''
                          ? 'Choose a class and subject first.'
                          : undefined
                }
            />
        </FormPage>
    );
}
