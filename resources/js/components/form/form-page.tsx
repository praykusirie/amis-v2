import { ErrorSummary } from '@/components/form/error-summary';
import { useUnsavedChanges } from '@/components/form/use-unsaved-changes';
import { PageHeader } from '@/components/page-header';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { useEffect, type FormEvent, type ReactNode } from 'react';

interface Props {
    title: string;
    description?: string;
    breadcrumbs: BreadcrumbItem[];
    errors: Record<string, string | undefined>;
    /** Pass labels to show the error summary (forms with more than 5 fields). */
    summaryLabels?: Record<string, string>;
    /** Pass `form.isDirty` to guard against leaving unsaved changes. Leave out for forms that should not guard. */
    dirty?: boolean;
    processing?: boolean;
    onSubmit: (e: FormEvent) => void;
    /** Rendered below the form (for example a second, separate form). */
    after?: ReactNode;
    children: ReactNode;
}

/** PageHeader, form container, error summary, focus on the first invalid field, and the opt-in unsaved-changes guard. */
export function FormPage({ title, description, breadcrumbs, errors, summaryLabels, dirty = false, processing, onSubmit, after, children }: Props) {
    const { dialog } = useUnsavedChanges(dirty, processing);

    // A failed submit gives Inertia a fresh errors object each time, so this runs on every failure.
    useEffect(() => {
        const first = Object.keys(errors).find((k) => errors[k] && document.getElementById(k));
        if (first) {
            document.getElementById(first)?.focus();
        }
    }, [errors]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title={title} description={description} />
                <form onSubmit={onSubmit} className="max-w-2xl space-y-6">
                    {summaryLabels && <ErrorSummary errors={errors} labels={summaryLabels} />}
                    {children}
                </form>
                {after}
            </div>
            {dialog}
        </AppLayout>
    );
}

export function FormSection({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return (
        <fieldset className="space-y-4">
            <legend className="text-base font-semibold">{title}</legend>
            {description && <p className="text-muted-foreground -mt-2 text-sm">{description}</p>}
            {children}
        </fieldset>
    );
}
