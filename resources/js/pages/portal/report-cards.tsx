import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import PortalLayout from '@/layouts/portal-layout';
import { type PortalCard, type PortalChild, type PortalSwitcherChild } from '@/types/portal';
import { Head } from '@inertiajs/react';
import { Download, FileText } from 'lucide-react';

/** The published report cards of one child. Download only: no marks or comments on this page. */
export default function PortalReportCards({ child, switcher, cards }: { child: PortalChild; switcher: PortalSwitcherChild[]; cards: PortalCard[] }) {
    return (
        <PortalLayout switcher={switcher} childId={child.id} tab="report-cards">
            <Head title={`Report cards: ${child.name}`} />
            <h1 className="mb-4 text-2xl font-bold tracking-tight">Report cards</h1>
            {cards.length === 0 ? (
                <EmptyState
                    icon={FileText}
                    title="No published report cards yet"
                    description="When the school publishes a report card, it appears here."
                />
            ) : (
                <TooltipProvider delayDuration={200}>
                    <ul className="bg-card divide-y rounded-xl border" aria-label={`Report cards of ${child.name}`}>
                        {cards.map((card) => (
                            <li key={card.uuid} className="flex items-center justify-between gap-3 p-4">
                                <div>
                                    <p className="text-sm font-medium">{card.term}</p>
                                    {card.published_on && <p className="text-muted-foreground text-xs">Published {card.published_on}</p>}
                                </div>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <Button variant="outline" size="icon" asChild className="size-11">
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
                </TooltipProvider>
            )}
        </PortalLayout>
    );
}
