import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import AppLogoIcon from '@/components/app-logo-icon';
import PaginationNav from '@/components/pagination-nav';
import { Button } from '@/components/ui/button';
import { create, index, show } from '@/routes/miners';
import type { Miner, Paginated } from '@/types';

export default function MinersIndex({ miners }: { miners: Paginated<Miner> }) {
    const hasMiners = miners.total > 0;

    return (
        <>
            <Head title="Miners" />
            <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
                <header className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Miners
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Your machines, the pool each one mines for, and its
                            worker.
                        </p>
                    </div>
                    {hasMiners && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus />
                                Add miner
                            </Link>
                        </Button>
                    )}
                </header>

                {hasMiners ? (
                    <>
                        <ul className="divide-y divide-border overflow-hidden rounded-xl glass">
                            {miners.data.map((miner) => (
                                <li key={miner.id}>
                                    <MinerRow miner={miner} />
                                </li>
                            ))}
                        </ul>
                        <PaginationNav page={miners} label="Miner pages" />
                    </>
                ) : (
                    <EmptyFleet />
                )}
            </div>
        </>
    );
}

function MinerRow({ miner }: { miner: Miner }) {
    return (
        <Link
            href={show(miner.id)}
            prefetch
            className="group flex items-center gap-4 px-4 py-3 transition-colors hover:bg-accent/50 focus-visible:bg-accent/50 focus-visible:outline-none sm:px-5"
        >
            <div className="grid min-w-0 flex-1 gap-1 md:grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)] md:items-center md:gap-6">
                <div className="min-w-0">
                    <p className="truncate font-medium">{miner.name}</p>
                    <p className="truncate font-mono text-xs text-muted-foreground">
                        {miner.ip_address} · {miner.worker_name}
                    </p>
                </div>
                <p
                    className="truncate font-mono text-xs text-muted-foreground md:text-sm md:text-foreground"
                    title={miner.pool_url}
                >
                    {miner.pool_url}
                </p>
            </div>
            <ChevronRight className="size-4 shrink-0 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
        </Link>
    );
}

function EmptyFleet() {
    return (
        <section className="flex flex-1 flex-col items-center justify-center gap-3 rounded-lg border border-dashed px-6 py-16 text-center">
            <span className="flex size-12 items-center justify-center rounded-2xl tile-copper">
                <AppLogoIcon className="size-7" />
            </span>
            <h2 className="text-lg font-semibold">No miners yet</h2>
            <p className="max-w-sm text-sm text-muted-foreground">
                Add a miner with its IP address, pool, and worker name. Every
                pool it is pointed at is kept in its history.
            </p>
            <Button asChild className="mt-2">
                <Link href={create()}>
                    <Plus />
                    Add miner
                </Link>
            </Button>
        </section>
    );
}

MinersIndex.layout = {
    breadcrumbs: [{ title: 'Miners', href: index() }],
};
