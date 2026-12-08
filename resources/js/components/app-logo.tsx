import { usePage } from '@inertiajs/react';

import AppLogoIcon from '@/components/app-logo-icon';
import { cn } from '@/lib/utils';

/**
 * The mark and the app name. `lg` is for the sparse public and sign-in pages;
 * the default fits the sidebar header, which also shows the mark alone when
 * collapsed. `lg` stays default-sized on phones so the header fits at 320px.
 */
export default function AppLogo({
    size = 'default',
}: {
    size?: 'default' | 'lg';
}) {
    const { name } = usePage().props;
    const large = size === 'lg';

    return (
        <>
            <div
                className={cn(
                    'flex aspect-square items-center justify-center bg-board text-copper',
                    large
                        ? 'size-8 rounded-md sm:size-12 sm:rounded-xl'
                        : 'size-8 rounded-md',
                )}
            >
                <AppLogoIcon
                    className={large ? 'size-5 sm:size-8' : 'size-5'}
                />
            </div>
            <div
                className={cn(
                    'grid flex-1 text-left',
                    large ? 'ml-1 sm:ml-3' : 'ml-1',
                )}
            >
                <span
                    className={cn(
                        'truncate font-display leading-tight font-semibold tracking-wide',
                        large ? 'text-base sm:text-2xl' : 'text-base',
                    )}
                >
                    {name}
                </span>
            </div>
        </>
    );
}
