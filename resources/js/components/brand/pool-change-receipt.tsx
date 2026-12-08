/**
 * A sample audit entry for the landing page. Values use documentation-only
 * IP ranges (RFC 5737) and the reserved example.com domain.
 */
export function PoolChangeReceipt() {
    return (
        <figure className="w-full max-w-md rounded-lg bg-board/95 p-5 text-silk shadow-2xl ring-1 ring-board-line backdrop-blur-sm">
            <figcaption className="flex items-baseline justify-between gap-4">
                <span className="font-display text-lg font-semibold">
                    Pool changed
                </span>
                <span className="text-sm text-tin">just now</span>
            </figcaption>
            <dl className="mt-4 grid grid-cols-[4.5rem_1fr] gap-x-3 gap-y-2 text-sm">
                <dt className="text-tin">Miner</dt>
                <dd>
                    rack-b-07{' '}
                    <span className="font-mono text-xs text-tin">
                        10.0.4.27
                    </span>
                </dd>
                <dt className="text-tin">From</dt>
                <dd className="truncate font-mono text-xs leading-5 text-tin line-through decoration-tin/60">
                    stratum+tcp://eu1.pool.example.com:3333
                </dd>
                <dt className="text-tin">To</dt>
                <dd
                    className="animate-in truncate font-mono text-xs leading-5 text-copper duration-500 fill-mode-both fade-in slide-in-from-left-2 motion-reduce:animate-none"
                    style={{ animationDelay: '1100ms' }}
                >
                    stratum+ssl://eu1.pool.example.com:4443
                </dd>
                <dt className="text-tin">By</dt>
                <dd>
                    You, from{' '}
                    <span className="font-mono text-xs">203.0.113.9</span>
                </dd>
            </dl>
        </figure>
    );
}
