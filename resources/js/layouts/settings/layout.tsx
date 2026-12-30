import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { KeyRound, Laptop, Palette, ShieldCheck, User, type LucideIcon } from 'lucide-react';

const ICONS: Record<string, LucideIcon> = {
    Profile: User,
    Password: KeyRound,
    'Two-Factor Auth': ShieldCheck,
    Sessions: Laptop,
    Appearance: Palette,
};

const sidebarNavItems: NavItem[] = [
    {
        title: 'Profile',
        url: '/settings/profile',
        icon: null,
    },
    {
        title: 'Password',
        url: '/settings/password',
        icon: null,
    },
    {
        title: 'Two-Factor Auth',
        url: '/settings/two-factor',
        icon: null,
    },
    {
        title: 'Sessions',
        url: '/settings/sessions',
        icon: null,
    },
    {
        title: 'Appearance',
        url: '/settings/appearance',
        icon: null,
    },
];

export default function SettingsLayout({ children }: { children: React.ReactNode }) {
    const currentPath = window.location.pathname;

    return (
        <div className="px-4 py-6 sm:px-6">
            <PageHeader title="Settings" description="Manage your profile and account settings" />

            <div className="flex flex-col gap-6 lg:flex-row">
                <aside className="w-full lg:w-56 lg:shrink-0">
                    <nav aria-label="Settings" className="bg-card flex flex-col gap-1 rounded-xl border p-2">
                        {sidebarNavItems.map((item) => {
                            const Icon = ICONS[item.title];
                            const active = currentPath === item.url;

                            return (
                                <Button
                                    key={item.url}
                                    variant="ghost"
                                    asChild
                                    className={cn(
                                        'w-full justify-start gap-3 [@media(pointer:coarse)]:min-h-11',
                                        active && 'bg-primary/10 text-primary hover:bg-primary/10 font-semibold',
                                    )}
                                >
                                    <Link href={item.url} prefetch aria-current={active ? 'page' : undefined}>
                                        {Icon && <Icon aria-hidden />}
                                        {item.title}
                                    </Link>
                                </Button>
                            );
                        })}
                    </nav>
                </aside>

                <div className="bg-card min-w-0 flex-1 rounded-xl border p-5 sm:p-6">
                    <section className="max-w-xl space-y-10">{children}</section>
                </div>
            </div>
        </div>
    );
}
