import { Head, Link, usePage } from '@inertiajs/react';
import { ShieldAlert, ShieldCheck } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { edit as security } from '@/routes/security';

export default function Dashboard() {
    const { auth } = usePage().props;
    const firstName = auth.user.name.split(' ')[0];

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
                <h1 className="text-2xl font-semibold tracking-tight">
                    Welcome, {firstName}
                </h1>

                {auth.user.two_factor_enabled ? (
                    <p className="flex items-center gap-2 text-sm text-muted-foreground">
                        <ShieldCheck className="size-4 text-success" />
                        Two-factor authentication is on.
                    </p>
                ) : (
                    <section className="flex flex-col gap-4 rounded-lg border border-primary/40 bg-primary/5 p-5 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex gap-3">
                            <ShieldAlert className="mt-0.5 size-5 shrink-0 text-primary dark:text-copper" />
                            <div>
                                <h2 className="font-semibold">
                                    Turn on two-factor authentication
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Anyone with your password can repoint your
                                    miners. A code from your authenticator app
                                    stops that.
                                </p>
                            </div>
                        </div>
                        <Button asChild className="shrink-0">
                            <Link href={security()}>Set up 2FA</Link>
                        </Button>
                    </section>
                )}

                <section className="flex flex-1 flex-col items-center justify-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                    <span className="flex size-12 items-center justify-center rounded-md bg-board text-copper">
                        <AppLogoIcon className="size-7" />
                    </span>
                    <h2 className="text-lg font-semibold">No miners yet</h2>
                    <p className="max-w-sm text-sm text-muted-foreground">
                        Miners you add will show up here with their pool and
                        worker.
                    </p>
                </section>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
