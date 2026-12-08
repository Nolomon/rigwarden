import { Head, Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { Hashboard } from '@/components/brand/hashboard';
import { PoolChangeReceipt } from '@/components/brand/pool-change-receipt';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';

const facts = [
    {
        term: 'Your miners only',
        detail: 'Every miner belongs to one account. Other people’s machines never show up, and their addresses answer “not found”.',
    },
    {
        term: 'Pool URLs that work',
        detail: 'Only stratum+tcp:// and stratum+ssl:// addresses with a host and port are accepted, so a typo can’t send hashrate nowhere.',
    },
    {
        term: 'A history you can trust',
        detail: 'Each change records who made it, when, from which IP address, and the old and new pool. Nobody can edit it afterwards.',
    },
];

export default function Welcome() {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Pool control for your mining fleet" />
            <div className="flex min-h-dvh flex-col bg-background text-foreground">
                <header className="mx-auto flex w-full max-w-6xl items-center justify-between gap-4 px-4 py-5 sm:px-6">
                    <Link
                        href={home()}
                        className="flex items-center gap-1 rounded-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <AppLogo />
                    </Link>
                    <nav className="flex items-center gap-2">
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>Open dashboard</Link>
                            </Button>
                        ) : (
                            <>
                                <Button variant="ghost" asChild>
                                    <Link href={login()}>Log in</Link>
                                </Button>
                                <Button asChild className="max-sm:hidden">
                                    <Link href={register()}>
                                        Create account
                                    </Link>
                                </Button>
                            </>
                        )}
                    </nav>
                </header>

                <main className="mx-auto grid w-full max-w-6xl flex-1 gap-10 px-4 pt-6 pb-16 sm:px-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)] lg:items-center lg:gap-14 lg:pt-12">
                    <section>
                        <h1 className="text-4xl leading-[1.05] font-semibold tracking-tight text-balance sm:text-5xl lg:text-6xl">
                            Point every miner at the right pool.
                        </h1>
                        <p className="mt-6 max-w-xl text-lg leading-relaxed text-muted-foreground">
                            Rigwarden keeps your machines’ pool settings in one
                            place. Every change is checked, rate-limited, and
                            written to a history that can’t be edited, behind a
                            sign-in you can lock with two-factor authentication.
                        </p>
                        <div className="mt-8 flex flex-wrap gap-3">
                            {auth.user ? (
                                <Button size="lg" asChild>
                                    <Link href={dashboard()}>
                                        Open dashboard
                                    </Link>
                                </Button>
                            ) : (
                                <>
                                    <Button size="lg" asChild>
                                        <Link href={register()}>
                                            Create account
                                        </Link>
                                    </Button>
                                    <Button size="lg" variant="outline" asChild>
                                        <Link href={login()}>Log in</Link>
                                    </Button>
                                </>
                            )}
                        </div>
                    </section>

                    <Hashboard className="min-h-80">
                        <PoolChangeReceipt />
                    </Hashboard>
                </main>

                <section className="border-t">
                    <dl className="mx-auto grid w-full max-w-6xl gap-x-10 gap-y-8 px-4 py-12 sm:grid-cols-3 sm:px-6">
                        {facts.map((fact) => (
                            <div key={fact.term}>
                                <dt className="font-display text-lg font-semibold">
                                    {fact.term}
                                </dt>
                                <dd className="mt-2 leading-relaxed text-muted-foreground">
                                    {fact.detail}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </section>
            </div>
        </>
    );
}
