import { FormActions } from '@/components/form/form-actions';
import { FormField } from '@/components/form/form-field';
import { FormPage } from '@/components/form/form-page';
import { Input } from '@/components/ui/input';
import { type BreadcrumbItem } from '@/types';
import { useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';

interface Props {
    pair: { class_id: number; subject_id: number; term_id: number; class: string; subject: string; term: string };
    daily: boolean;
    limits: string;
}

/** Step 1 of 3: choose the file. The class, subject and term are fixed by the screen you came from, never read from the file. */
export default function SchemeImportUpload({ pair, daily, limits }: Props) {
    const form = useForm<{ class_id: number; subject_id: number; term_id: number; file: File | null }>({
        class_id: pair.class_id,
        subject_id: pair.subject_id,
        term_id: pair.term_id,
        file: null,
    });
    const back = `/planning/schemes/${pair.class_id}/${pair.subject_id}?term=${pair.term_id}`;
    const level = daily ? 'primary' : 'secondary';

    return (
        <FormPage
            title="Upload an existing scheme"
            description={`${pair.class}, ${pair.subject}, ${pair.term}. Rows are added as drafts; nothing you or anyone already wrote is overwritten.`}
            breadcrumbs={
                [
                    { title: 'Schemes of work', href: '/planning' },
                    { title: `${pair.class}, ${pair.subject}`, href: back },
                    { title: 'Upload', href: '#' },
                ] satisfies BreadcrumbItem[]
            }
            errors={form.errors}
            dirty={form.isDirty}
            processing={form.processing}
            onSubmit={(e) => {
                e.preventDefault();
                form.post('/planning/import', { forceFormData: true });
            }}
        >
            <div className="text-muted-foreground space-y-2 text-sm">
                <p>
                    Teachers often keep their scheme in a Word or Excel table. Word (.docx) and PDF files cannot be read: copy the table into Excel,
                    or save it as CSV, then upload it here.
                </p>
                <p>
                    <a href={`/planning/import/template?level=${level}`} className="text-primary inline-flex min-h-11 items-center gap-1 underline">
                        <Download aria-hidden className="size-4" /> Download an empty {level} template (CSV)
                    </a>
                </p>
            </div>
            <FormField id="file" label="Scheme file" required helper={limits} error={form.errors.file}>
                {(control) => (
                    <Input
                        {...control}
                        type="file"
                        accept=".xlsx,.csv"
                        className="max-md:h-11"
                        onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                    />
                )}
            </FormField>
            <FormActions
                processing={form.processing}
                submitLabel="Upload and preview"
                processingLabel="Reading the file…"
                cancelHref={back}
                disabledReason={form.data.file === null ? 'Choose a file first.' : undefined}
            />
        </FormPage>
    );
}
