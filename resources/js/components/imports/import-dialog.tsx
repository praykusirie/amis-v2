import { CheckField } from '@/components/form/check-field';
import { SelectField } from '@/components/form/select-field';
import ReasonField from '@/components/identity/reason-field';
import { FileDropZone } from '@/components/imports/file-drop-zone';
import { InlineSpinner } from '@/components/inline-spinner';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useForm, usePage } from '@inertiajs/react';
import { Upload } from 'lucide-react';
import { useState } from 'react';

export type ImportKind = 'students' | 'staff' | 'teaching_load';

export interface ImportClassOption {
    id: number;
    name: string;
}

interface ImportDialogProps {
    kind: ImportKind;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    classes?: ImportClassOption[];
}

const TITLES: Record<ImportKind, string> = {
    students: 'Import students',
    staff: 'Import staff',
    teaching_load: 'Import teaching load',
};

const STORE_ROUTES: Record<ImportKind, string> = {
    students: 'imports.students.store',
    staff: 'imports.staff.store',
    teaching_load: 'imports.teaching-load.store',
};

function KindHelp({ kind }: { kind: ImportKind }) {
    if (kind === 'students') {
        return (
            <>
                Upload a CSV or XLSX file. Max 5 MB, 2,000 rows.{' '}
                <a href={route('imports.template.students')} className="underline">
                    Download template
                </a>
            </>
        );
    }
    if (kind === 'staff') {
        return (
            <>
                Upload a CSV or XLSX file of staff records. Max 5 MB. Required columns: <code>full_name</code>, <code>email</code>. Optional:{' '}
                <code>role</code>, <code>sections</code>, <code>phone</code>, <code>job_title</code>, <code>department</code>,{' '}
                <code>employment_type</code>, <code>homeroom_class</code>, <code>assistant_class</code>, <code>active</code>. The primary layout (
                <code>SchoolEmail</code>, <code>FullName</code> and so on) works too.
            </>
        );
    }
    return (
        <>
            Upload a CSV or XLSX file of teacher assignments. Max 5 MB. Primary layout: <code>TeacherEmail</code>, <code>SubjectName</code>,{' '}
            <code>ClassName</code>. v1 layout: <code>Teachers Name</code>, <code>Subjects</code>, with an optional <code>S/N</code>.
        </>
    );
}

/**
 * The first step of an import (choose the file and options) in a pop-up on the list page.
 * Check, review, import and result stay on their own pages.
 */
export function ImportDialog({ kind, open, onOpenChange, classes = [] }: ImportDialogProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm<{
        file: File | null;
        default_class_id: string;
        update_contacts_only: boolean;
        send_now: boolean;
        update_roles: boolean;
        reason: string;
    }>({
        file: null,
        default_class_id: '',
        update_contacts_only: false,
        send_now: false,
        update_roles: false,
        reason: '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        post(route(STORE_ROUTES[kind]), { forceFormData: true });
    }

    function handleOpenChange(next: boolean) {
        if (!next) {
            reset();
            clearErrors();
        }
        onOpenChange(next);
    }

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Upload className="h-5 w-5" aria-hidden="true" />
                        {TITLES[kind]}
                    </DialogTitle>
                    <DialogDescription>
                        <KindHelp kind={kind} />
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={submit} className="space-y-5">
                    <FileDropZone
                        file={data.file}
                        onChange={(file) => setData('file', file)}
                        error={errors.file}
                        hint={kind === 'students' ? 'CSV or XLSX, up to 5 MB and 2,000 rows' : 'CSV or XLSX, up to 5 MB'}
                        templateHref={kind === 'students' ? route('imports.template.students') : undefined}
                    />

                    {kind === 'students' && (
                        <>
                            <SelectField
                                id="default_class_id"
                                label="Default class"
                                helper="Used for rows in a file without a class column."
                                placeholder="None — the file must contain a class column"
                                clearLabel="None — the file must contain a class column"
                                value={data.default_class_id}
                                onChange={(v) => setData('default_class_id', v)}
                                options={classes.map((c) => ({ value: String(c.id), label: c.name }))}
                                error={errors.default_class_id}
                            />
                            <CheckField
                                id="update_contacts_only"
                                label="Update guardian contacts only"
                                helper="Does not add new students, and leaves existing students' fields unchanged."
                                checked={data.update_contacts_only}
                                onChange={(v) => setData('update_contacts_only', v)}
                            />
                        </>
                    )}

                    {kind === 'staff' && (
                        <>
                            <CheckField
                                id="send_now"
                                label="Send the set-password email immediately"
                                helper="Off by default. Leave it off to send the emails manually later."
                                checked={data.send_now}
                                onChange={(v) => setData('send_now', v)}
                            />
                            <CheckField
                                id="update_roles"
                                label="Apply role changes to existing staff"
                                helper="Off by default. Only profile fields are updated."
                                checked={data.update_roles}
                                onChange={(v) => setData('update_roles', v)}
                            />
                            <ReasonField
                                id="reason"
                                value={data.reason}
                                onChange={(v) => setData('reason', v)}
                                error={errors.reason}
                                hint="Required (10+ characters) when you apply role changes, or when the file sets sections for existing staff. You will be asked for your password."
                            />
                            <div className="border-warning/30 bg-warning-bg text-warning rounded-md border p-3 text-sm">
                                <strong>Note:</strong> The <code>super_admin</code> role cannot be imported. Unknown roles and{' '}
                                <code>exam_reviewer</code> without a head/deputy role will be row errors.
                            </div>
                        </>
                    )}

                    {kind === 'teaching_load' && (
                        <div className="border-warning/30 bg-warning-bg text-warning rounded-md border p-3 text-sm">
                            <strong>Note:</strong> Teachers are matched by email (primary layout) or by name (v1 layout). An ambiguous name match is a
                            row error. Duplicate assignments are skipped automatically.
                        </div>
                    )}

                    <div className="flex flex-wrap items-center gap-3">
                        <Button
                            type="submit"
                            className="max-md:h-11"
                            disabled={processing || !data.file}
                            aria-describedby={!data.file ? 'import-file-why' : undefined}
                        >
                            {processing ? <InlineSpinner label="Uploading…" /> : 'Upload and validate'}
                        </Button>
                        <Button type="button" variant="outline" className="max-md:h-11" onClick={() => handleOpenChange(false)}>
                            Cancel
                        </Button>
                        {!data.file && (
                            <p id="import-file-why" className="text-muted-foreground text-sm">
                                Choose a file to continue.
                            </p>
                        )}
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Import button for a list page header. Opens the pop-up on click, or straight away when the page is
 * opened with ?import=1 (that is where the old upload addresses now lead).
 */
export function ImportButton({ kind, classes }: { kind: ImportKind; classes?: ImportClassOption[] }) {
    const { url } = usePage();
    const [open, setOpen] = useState(() => new URLSearchParams(url.split('?')[1] ?? '').get('import') === '1');

    return (
        <>
            <Button type="button" variant="outline" className="max-md:h-11" onClick={() => setOpen(true)}>
                <Upload aria-hidden /> Import
            </Button>
            <ImportDialog kind={kind} open={open} onOpenChange={setOpen} classes={classes} />
        </>
    );
}
