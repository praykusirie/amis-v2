import fullLogoUrl from '@/../images/amis-web-logo-304x73.png';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    const { flash } = usePage<SharedData>().props;

    return (
        <div className="bg-background flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
            <a
                href="#main-content"
                className="focus:bg-primary focus:text-primary-foreground sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded focus:px-3 focus:py-2 focus:outline-none"
            >
                Skip to main content
            </a>
            <div id="main-content" tabIndex={-1} className="w-full max-w-sm">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <Link href={route('home')} className="flex flex-col items-center gap-2 font-medium">
                            <img
                                src={fullLogoUrl}
                                width={200}
                                height={48}
                                alt="Arusha Meru International School"
                                className="max-w-[200px] object-contain"
                            />
                            <span className="sr-only">{title}</span>
                        </Link>

                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-medium">{title}</h1>
                            <p className="text-muted-foreground text-center text-sm">{description}</p>
                        </div>
                    </div>

                    {flash.message && (
                        <div role="status" className="border-warning/30 bg-warning-bg text-warning rounded-md border px-4 py-3 text-sm">
                            {flash.message}
                        </div>
                    )}

                    {children}
                </div>
            </div>
        </div>
    );
}
