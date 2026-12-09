import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Plus, ShieldAlert, ShieldCheck } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/datetime';
import { dashboard } from '@/routes';
import { create, index, show } from '@/routes/miners';
import { edit as security } from '@/routes/security';
import type { FleetPoolChange } from '@/types';

export default function Dashboard({
    minersCount,
    recentPoolChanges,
}: {
    minersCount: number;
    recentPoolChanges: FleetPoolChange[];
}) {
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

                {minersCount === 0 ? (
                    <section className="flex flex-1 flex-col items-center justify-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
                        <span className="flex size-12 items-center justify-center rounded-2xl tile-copper">
                            <AppLogoIcon className="size-7" />
                        </span>
                        <h2 className="text-lg font-semibold">No miners yet</h2>
                        <p className="max-w-sm text-sm text-muted-foreground">
                            Miners you add will show up here with their pool and
                            worker.
                        </p>
                        <Button asChild className="mt-2">
                            <Link href={create()}>
                                <Plus />
                                Add miner
                            </Link>
                        </Button>
                    </section>
                ) : (
                    <section
                        aria-labelledby="recent-pool-changes"
                        className="grid gap-4 rounded-xl glass p-5 sm:p-6"
                    >
                        <header className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2
                                    id="recent-pool-changes"
                                    className="font-semibold"
                                >
                                    Recent pool changes
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Across your {minersCount}{' '}
                                    {minersCount === 1 ? 'miner' : 'miners'}.
                                    Check that you made each one.
                                </p>
                            </div>
                            <Button variant="ghost" size="sm" asChild>
                                <Link href={index()}>
                                    View miners
                                    <ArrowRight />
                                </Link>
                            </Button>
                        </header>
                        <ul className="divide-y divide-border">
                            {recentPoolChanges.map((change) => (
                                <li key={change.id}>
                                    <Link
                                        href={show(change.miner.id)}
                                        className="flex flex-col gap-0.5 py-3 hover:text-foreground sm:flex-row sm:items-baseline sm:justify-between sm:gap-4"
                                    >
                                        <span className="min-w-0">
                                            <span className="font-medium">
                                                {change.miner.name}
                                            </span>
                                            <span className="text-muted-foreground">
                                                {change.old_pool_url === null
                                                    ? ' added with '
                                                    : ' moved to '}
                                            </span>
                                            <span
                                                className="block truncate font-mono text-sm sm:inline sm:break-all sm:whitespace-normal"
                                                title={change.new_pool_url}
                                            >
                                                {change.new_pool_url}
                                            </span>
                                        </span>
                                        <time
                                            dateTime={change.created_at}
                                            className="shrink-0 text-xs text-muted-foreground"
                                            suppressHydrationWarning
                                        >
                                            {formatDateTime(change.created_at)}
                                        </time>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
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
