import { FormActions } from '@/components/form/form-actions';
import { FormPage } from '@/components/form/form-page';
import { SelectField } from '@/components/form/select-field';
import { TextField } from '@/components/form/text-field';
import { type BreadcrumbItem } from '@/types';
import { useForm } from '@inertiajs/react';

interface Props {
    window: { id: number; title: string; section_id: number; status: 'open' | 'closed'; opens_at: string; closes_at: string } | null;
    sections: { id: number; name: string }[];
}

const LABELS = { section_id: 'Section', title: 'Title', opens_at: 'Opens', closes_at: 'Closes' };

export default function ExamWindowForm({ window, sections }: Props) {
    const form = useForm({
        section_id: window ? String(window.section_id) : '',
        title: window?.title ?? '',
        opens_at: window?.opens_at ?? '',
        closes_at: window?.closes_at ?? '',
        status: window?.status ?? 'open',
    });
    const { data, setData, errors } = form;

    return (
        <FormPage
            title={window ? 'Edit window' : 'Open a submission window'}
            description="Times are school time. The window belongs to the current term of the section."
            breadcrumbs={
                [
                    { title: 'Exam windows', href: '/exams/windows' },
                    { title: window ? 'Edit' : 'New', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
            errors={errors}
            summaryLabels={LABELS}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                if (window) form.put(`/exams/windows/${window.id}`);
                else form.post('/exams/windows');
            }}
        >
            <SelectField
                id="section_id"
                label="Section"
                required
                placeholder="Choose a section"
                helper={window ? 'The section of a window cannot change.' : undefined}
                value={data.section_id}
                onChange={(v) => !window && setData('section_id', v)}
                options={sections.filter((s) => !window || s.id === window.section_id).map((s) => ({ value: String(s.id), label: s.name }))}
                error={errors.section_id}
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
            <TextField
                id="opens_at"
                label="Opens"
                type="datetime-local"
                required
                value={data.opens_at}
                onChange={(v) => setData('opens_at', v)}
                error={errors.opens_at}
            />
            <TextField
                id="closes_at"
                label="Closes"
                type="datetime-local"
                required
                value={data.closes_at}
                onChange={(v) => setData('closes_at', v)}
                error={errors.closes_at}
            />
            {window && (
                <SelectField
                    id="status"
                    label="Status"
                    required
                    placeholder="Choose"
                    value={data.status}
                    onChange={(v) => setData('status', v as 'open' | 'closed')}
                    options={[
                        { value: 'open', label: 'Open between the two times' },
                        { value: 'closed', label: 'Closed' },
                    ]}
                    error={errors.status}
                />
            )}
            <FormActions
                processing={form.processing}
                submitLabel={window ? 'Save window' : 'Open window'}
                processingLabel="Saving…"
                cancelHref="/exams/windows"
            />
        </FormPage>
    );
}
