import { Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import AppLogoIcon from '@/components/app-logo-icon';
import { Hashboard } from '@/components/brand/hashboard';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSplitLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    const { name } = usePage().props;

    return (
        <div className="grid min-h-dvh lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
            <aside className="relative hidden flex-col justify-between gap-10 overflow-hidden border-r border-(--glass-border) p-10 lg:flex">
                <Link
                    href={home()}
                    className="relative z-10 flex w-fit items-center gap-1 rounded-md focus-visible:ring-2 focus-visible:ring-copper focus-visible:outline-none"
                >
                    <AppLogo size="lg" />
                </Link>
                <Hashboard className="ring-0" />
                <p className="max-w-sm font-display text-xl leading-snug font-medium text-balance">
                    Pool control for your mining fleet, with every change on
                    record.
                </p>
            </aside>

            <main className="flex items-center justify-center px-4 py-10 sm:px-8">
                <div className="flex w-full max-w-sm flex-col gap-6">
                    <Link
                        href={home()}
                        className="flex items-center gap-2 self-start lg:hidden"
                        aria-label={`${name} home`}
                    >
                        <span className="flex size-10 items-center justify-center rounded-xl tile-copper">
                            <AppLogoIcon className="size-6" />
                        </span>
                    </Link>
                    <div className="flex flex-col gap-2">
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {title}
                        </h1>
                        <p className="text-sm text-balance text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    {children}
                </div>
            </main>
        </div>
    );
}
