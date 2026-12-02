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
            <div className="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6">
                <div className="text-center">
                    <p className="text-primary text-6xl font-bold">{status}</p>
                    <h1 className="mt-3 text-2xl font-semibold">{label}</h1>
                    <p className="text-muted-foreground mt-2 text-sm">{description}</p>
                    <Link href={route('home')} className="text-primary mt-6 inline-block text-sm underline underline-offset-4">
                        Go back home
                    </Link>
                </div>
            </div>
        </>
    );
}
