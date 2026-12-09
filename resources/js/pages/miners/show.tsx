import { Head, setLayoutProps } from '@inertiajs/react';
import ChangePoolDialog from '@/components/change-pool-dialog';
import PoolHistory from '@/components/pool-history';
import { index, show } from '@/routes/miners';
import type { Miner, Paginated, PoolChange } from '@/types';

export default function ShowMiner({
    miner,
    history,
}: {
    miner: Miner;
    history: Paginated<PoolChange>;
}) {
    setLayoutProps({
        breadcrumbs: [
            { title: 'Miners', href: index() },
            { title: miner.name, href: show(miner.id) },
        ],
    });

    return (
        <>
            <Head title={miner.name} />
            <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
                <h1 className="truncate text-2xl font-semibold tracking-tight">
                    {miner.name}
                </h1>

                <dl className="grid gap-4 rounded-xl glass p-5 sm:grid-cols-2 sm:p-6">
                    <Detail label="IP address" value={miner.ip_address} />
                    <Detail label="Worker name" value={miner.worker_name} />
                    <div className="grid gap-1 sm:col-span-2">
                        <dt className="text-sm text-muted-foreground">
                            Pool URL
                        </dt>
                        <dd className="flex flex-wrap items-center justify-between gap-3">
                            <span className="min-w-0 font-mono text-sm break-all">
                                {miner.pool_url}
                            </span>
                            <ChangePoolDialog miner={miner} />
                        </dd>
                    </div>
                </dl>

                <PoolHistory history={history} />
            </div>
        </>
    );
}

function Detail({ label, value }: { label: string; value: string }) {
    return (
        <div className="grid gap-1">
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="font-mono text-sm break-all">{value}</dd>
        </div>
    );
}
