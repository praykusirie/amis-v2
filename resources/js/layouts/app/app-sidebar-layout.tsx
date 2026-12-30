import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { BreadcrumbsProvider } from '@/components/breadcrumbs-context';
import { PageLoader } from '@/components/page-loader';
import { StartScreen } from '@/components/start-screen';
import { type BreadcrumbItem } from '@/types';

export default function AppSidebarLayout({ children, breadcrumbs = [] }: { children: React.ReactNode; breadcrumbs?: BreadcrumbItem[] }) {
    return (
        <BreadcrumbsProvider breadcrumbs={breadcrumbs}>
            <AppShell variant="sidebar">
                {/* Must be first in the DOM so the first Tab press lands on it, before sidebar links */}
                <a
                    href="#main-content"
                    className="focus:bg-primary focus:text-primary-foreground sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded focus:px-3 focus:py-2 focus:outline-none"
                >
                    Skip to main content
                </a>
                <StartScreen />
                <AppSidebar />
                <AppContent variant="sidebar">
                    <AppSidebarHeader />
                    <PageLoader />
                    {children}
                </AppContent>
            </AppShell>
        </BreadcrumbsProvider>
    );
}
