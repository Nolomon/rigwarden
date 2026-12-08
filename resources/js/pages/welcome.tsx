import { Head, Link, usePage } from '@inertiajs/react';
import AppLogo from '@/components/app-logo';
import { Hashboard } from '@/components/brand/hashboard';
import { Button } from '@/components/ui/button';
import { dashboard, home, login, register } from '@/routes';

const benefits = [
    {
        term: 'Hijacks leave a trail',
        detail: 'Every pool change is tied to an account, a time and an IP address. You know who repointed a miner and when, instead of finding out on payout day.',
    },
    {
        term: 'A leaked password isn’t enough',
        detail: 'Lock sign-in with two-factor authentication, and repeated changes are throttled, so one compromised login can’t quietly repoint your fleet.',
    },
    {
        term: 'Proof your clients can trust',
        detail: 'Running miners for others? Show exactly what changed, when and from where, from a history that can’t be edited.',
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
                        <AppLogo size="lg" />
                    </Link>
                    <nav className="flex items-center gap-2">
                        {auth.user ? (
                            <Button asChild>
                                <Link href={dashboard()}>Open dashboard</Link>
                            </Button>
                        ) : (
                            <>
                                <Button
                                    variant="ghost"
                                    className="max-sm:px-3"
                                    asChild
                                >
                                    <Link href={login()}>Log in</Link>
                                </Button>
                                <Button className="max-sm:px-3" asChild>
                                    <Link href={register()}>Sign up</Link>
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
                            Whoever controls a miner’s pool address collects its
                            earnings. Rigwarden keeps every pool setting in one
                            place and puts a name, a time and an IP address on
                            every change.
                        </p>
                    </section>

                    <Hashboard />
                </main>

                <section aria-labelledby="why-rigwarden" className="border-t">
                    <div className="mx-auto w-full max-w-6xl px-4 py-14 sm:px-6">
                        <h2
                            id="why-rigwarden"
                            className="max-w-2xl text-2xl font-semibold tracking-tight text-balance sm:text-3xl"
                        >
                            One edited address can send a miner’s earnings to
                            someone else.
                        </h2>
                        <dl className="mt-10 grid gap-x-10 gap-y-8 sm:grid-cols-3">
                            {benefits.map((benefit) => (
                                <div key={benefit.term}>
                                    <dt className="font-display text-lg font-semibold">
                                        {benefit.term}
                                    </dt>
                                    <dd className="mt-2 leading-relaxed text-muted-foreground">
                                        {benefit.detail}
                                    </dd>
                                </div>
                            ))}
                        </dl>
                    </div>
                </section>
            </div>
        </>
    );
}
