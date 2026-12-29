import { ErrorSummary } from '@/components/form/error-summary';
import { GoBackContext } from '@/components/form/form-actions';
import { useFocusFirstError } from '@/components/form/use-focus-first-error';
import { useUnsavedChanges } from '@/components/form/use-unsaved-changes';
import { PageHeader } from '@/components/page-header';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { uniqueSectionIds } from '@/lib/section-id';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { Children, createContext, isValidElement, useContext, type FormEvent, type ReactElement, type ReactNode } from 'react';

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
    /**
     * "sections" gives each FormSection its own card and a jump menu on the left (long forms with several parts).
     * The default keeps one card for the whole form.
     */
    layout?: 'single' | 'sections';
    /** Rendered below the form (for example a second, separate form). */
    after?: ReactNode;
    children: ReactNode;
}

/** PageHeader, form container, error summary, focus on the first invalid field, and the opt-in unsaved-changes guard. */
const SectionCardContext = createContext<{ ids: string[]; titles: string[] } | null>(null);

type SectionProps = { title: string; description?: string; children: ReactNode };

export function FormPage({
    title,
    description,
    breadcrumbs,
    errors,
    summaryLabels,
    dirty = false,
    processing,
    onSubmit,
    layout = 'single',
    after,
    children,
}: Props) {
    const { dialog, goBack } = useUnsavedChanges(dirty, processing);

    useFocusFirstError(errors);

    const sections = Children.toArray(children).filter((c): c is ReactElement<SectionProps> => isValidElement(c) && c.type === FormSection);
    const titles = sections.map((c) => c.props.title);
    const ids = uniqueSectionIds(titles);
    const withSections = layout === 'sections' && sections.length > 1;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={title} />
            <div className="px-4 py-6 sm:px-6">
                <PageHeader title={title} description={description} />
                {/* noValidate: the server checks every field, so an empty submit shows the inline errors and the summary instead of a browser tooltip. */}
                {withSections ? (
                    <div className="grid items-start gap-6 lg:grid-cols-[14rem_minmax(0,1fr)]">
                        <nav aria-label="Form sections" className="bg-card sticky top-20 hidden rounded-xl border lg:block">
                            <p className="border-b px-4 py-3 text-sm font-semibold">Form sections</p>
                            <ul className="p-2">
                                {titles.map((t, i) => (
                                    <li key={ids[i]}>
                                        <a
                                            href={`#${ids[i]}`}
                                            className="hover:bg-muted focus-visible:ring-ring block rounded-md px-3 py-2 text-sm outline-none focus-visible:ring-2"
                                        >
                                            {t}
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        </nav>
                        <form onSubmit={onSubmit} noValidate className="max-w-3xl space-y-4 [&_.sticky]:mx-0 [&_.sticky]:px-0">
                            {summaryLabels && <ErrorSummary errors={errors} labels={summaryLabels} />}
                            <GoBackContext.Provider value={goBack}>
                                <SectionCardContext.Provider value={{ ids, titles }}>{children}</SectionCardContext.Provider>
                            </GoBackContext.Provider>
                        </form>
                    </div>
                ) : (
                    <form onSubmit={onSubmit} noValidate className="max-w-2xl">
                        <Card>
                            <CardContent className="space-y-6 p-4 sm:p-6">
                                {summaryLabels && <ErrorSummary errors={errors} labels={summaryLabels} />}
                                <GoBackContext.Provider value={goBack}>{children}</GoBackContext.Provider>
                            </CardContent>
                        </Card>
                    </form>
                )}
                {after}
            </div>
            {dialog}
        </AppLayout>
    );
}

export function FormSection({ title, description, children }: SectionProps) {
    const cards = useContext(SectionCardContext);
    const index = cards ? cards.titles.indexOf(title) : -1;

    if (!cards || index === -1) {
        return (
            <fieldset className="space-y-4">
                <legend className="text-base font-semibold">{title}</legend>
                {description && <p className="text-muted-foreground -mt-2 text-sm">{description}</p>}
                {children}
            </fieldset>
        );
    }

    // Two sections with the same title take the id of the first; forms use distinct titles.
    const id = cards.ids[index];

    return (
        <Card id={id} className="scroll-mt-6 gap-0 overflow-hidden py-0">
            <fieldset aria-labelledby={`${id}-title`}>
                <div className="bg-muted/40 border-b px-5 py-3">
                    <h2 id={`${id}-title`} className="text-base font-semibold">
                        {title}
                    </h2>
                    {description && <p className="text-muted-foreground text-sm">{description}</p>}
                </div>
                <CardContent className="space-y-4 p-5">{children}</CardContent>
            </fieldset>
        </Card>
    );
}
