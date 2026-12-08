import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

// The server renders config('app.name') into the layout, so the title never
// drifts from the app name the way a build-time env variable can. During SSR
// there is no document yet, so the default name is used.
const appName =
    (typeof document === 'undefined'
        ? undefined
        : document
              .querySelector<HTMLMetaElement>('meta[name="application-name"]')
              ?.content.trim()) || 'Rigwarden';

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#e0924f',
    },
});

// This will set light / dark mode on load...
initializeTheme();
