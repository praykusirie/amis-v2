import { EmptyState } from '@/components/empty-state';
import { IconTile } from '@/components/icon-tile';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type ParentChild } from '@/types/report-cards';
import { Head } from '@inertiajs/react';
import { Download, FileText, GraduationCap } from 'lucide-react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Report cards', href: '/parent/report-cards' }];

/** A guardian's children and their published report cards. Download only: no marks or comments are shown on this page. */
export default function ParentReportCards({ children }: { children: ParentChild[] }) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Report cards" />
            <div className="space-y-4 px-4 py-6 sm:px-6">
                <PageHeader
                    title="Report cards"
                    description="The report cards the school has published for your children. Download a card as a PDF."
                />
                {children.length === 0 ? (
                    <EmptyState
                        icon={FileText}
                        title="No published report cards yet"
                        description="When the school publishes a report card for your child, it appears here."
                    />
                ) : (
                    <TooltipProvider delayDuration={200}>
                        <ul className="space-y-4" aria-label="Your children">
                            {children.map((child) => (
                                <li key={child.student_id} className="bg-card rounded-xl border">
                                    <div className="flex items-center gap-3 border-b p-4">
                                        <IconTile icon={GraduationCap} />
                                        <h2 className="font-medium">{child.name}</h2>
                                    </div>
                                    <ul aria-label={`Report cards of ${child.name}`} className="divide-y">
                                        {child.cards.map((card) => (
                                            <li key={card.uuid} className="flex items-center justify-between gap-3 p-4">
                                                <div>
                                                    <p className="text-sm font-medium">{card.term}</p>
                                                    {card.published_on && (
                                                        <p className="text-muted-foreground text-xs">Published {card.published_on}</p>
                                                    )}
                                                </div>
                                                <Tooltip>
                                                    <TooltipTrigger asChild>
                                                        <Button variant="outline" size="icon" asChild className="max-md:size-11">
                                                            {/* A plain link: the PDF must download, not open as an Inertia page. */}
                                                            <a
                                                                href={`/parent/report-cards/${card.uuid}/pdf`}
                                                                aria-label={`Download the ${card.term} report card of ${child.name}`}
                                                            >
                                                                <Download aria-hidden />
                                                            </a>
                                                        </Button>
                                                    </TooltipTrigger>
                                                    <TooltipContent>Download PDF</TooltipContent>
                                                </Tooltip>
                                            </li>
                                        ))}
                                    </ul>
                                </li>
                            ))}
                        </ul>
                    </TooltipProvider>
                )}
            </div>
        </AppLayout>
    );
}
