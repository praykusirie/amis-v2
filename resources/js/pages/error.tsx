import { ErrorState } from '@/components/error-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/react';

interface ErrorProps {
    status: number;
}

const labels: Record<number, string> = {
    403: 'Forbidden',
    404: 'Page Not Found',
    419: 'Page Expired',
    500: 'Server Error',
};

const descriptions: Record<number, string> = {
    403: "You don't have permission to access this page.",
    404: "The page you're looking for doesn't exist.",
    419: 'Your session has expired. Please refresh and try again.',
    500: 'Something went wrong on our end. Please try again later.',
};

export default function Error({ status }: ErrorProps) {
    const label = labels[status] ?? 'Error';
    const description = descriptions[status] ?? 'An unexpected error occurred.';

    return (
        <>
            <Head title={`${status} – ${label}`} />
            <div className="bg-background mx-auto flex min-h-svh max-w-lg flex-col justify-center p-6">
                <PageHeader title={`Error ${status}`} />
                <ErrorState title={label} message={description} />
                <Button asChild className="mt-6 self-start max-md:h-11">
                    <Link href={route('home')}>Go back home</Link>
                </Button>
            </div>
        </>
    );
}
