import fullLogoUrl from '@/../images/amis-web-logo-304x73.png';
import schoolPhotoUrl from '@/../images/school-building.jpg';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

/**
 * Split sign-in layout: the form on the left, a rounded photo of the school with a short note on the
 * right (large screens). On phones and tablets the photo becomes a short banner above the form.
 * Every sign-in style page (login, reset, two-factor, portal activation) renders inside this layout.
 */
export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    const { flash } = usePage<SharedData>().props;

    return (
        <div className="bg-background min-h-svh lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <a
                href="#main-content"
                className="focus:bg-primary focus:text-primary-foreground sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded focus:px-3 focus:py-2 focus:outline-none"
            >
                Skip to main content
            </a>

            <div className="flex min-h-svh flex-col p-4 lg:min-h-0 lg:p-0">
                <div aria-hidden="true" className="relative h-36 shrink-0 overflow-hidden rounded-2xl sm:h-44 lg:hidden">
                    <img src={schoolPhotoUrl} alt="" className="h-full w-full object-cover" />
                </div>

                <div className="flex flex-1 flex-col justify-center px-2 py-8 sm:px-6 lg:px-16">
                    <div id="main-content" tabIndex={-1} className="mx-auto w-full max-w-sm outline-none">
                        <div className="flex flex-col gap-8">
                            <div className="flex flex-col gap-5">
                                <Link href={route('home')} className="w-fit">
                                    <img
                                        src={fullLogoUrl}
                                        width={176}
                                        height={42}
                                        alt="Arusha Meru International School"
                                        className="max-w-[176px] object-contain"
                                    />
                                </Link>

                                <div className="space-y-1.5">
                                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                                    <p className="text-muted-foreground text-sm">{description}</p>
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
                    <p className="text-muted-foreground mx-auto mt-10 w-full max-w-sm text-xs">Need help? Ask the school office.</p>
                </div>
            </div>

            <div aria-hidden="true" className="hidden p-4 lg:block">
                <div className="sticky top-4 h-[calc(100svh-2rem)] overflow-hidden rounded-2xl">
                    <img src={schoolPhotoUrl} alt="" className="absolute inset-0 h-full w-full object-cover" />
                    <div className="absolute inset-0 bg-gradient-to-t from-black/55 via-black/5 to-transparent" />
                    <div className="absolute inset-x-6 bottom-6 rounded-2xl border border-white/35 bg-white/15 p-5 text-white backdrop-blur-md">
                        <p className="text-lg font-semibold">Truth Above All</p>
                        <p className="mt-1 text-sm text-white/90">
                            Marks, ratings and attendance in one place for every section, from Nursery to Year 13.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    );
}
