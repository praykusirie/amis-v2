import { ErrorSummary } from '@/components/form/error-summary';
import { GoBackContext } from '@/components/form/form-actions';
import { useFocusFirstError } from '@/components/form/use-focus-first-error';
import { useUnsavedChanges } from '@/components/form/use-unsaved-changes';
import { PageHeader } from '@/components/page-header';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { type FormEvent, type ReactNode } from 'react';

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
    const { dialog, goBack } = useUnsavedChanges(dirty, processing);

    useFocusFirstError(errors);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title={title} description={description} />
                {/* noValidate: the server checks every field, so an empty submit shows the inline errors and the summary instead of a browser tooltip. */}
                <form onSubmit={onSubmit} noValidate className="max-w-2xl">
                    <Card>
                        <CardContent className="space-y-6 p-4 sm:p-6">
                            {summaryLabels && <ErrorSummary errors={errors} labels={summaryLabels} />}
                            <GoBackContext.Provider value={goBack}>{children}</GoBackContext.Provider>
                        </CardContent>
                    </Card>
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
