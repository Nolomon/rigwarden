import { ArrowRight, History } from 'lucide-react';
import PaginationNav from '@/components/pagination-nav';
import { formatDateTime } from '@/lib/datetime';
import type { Paginated, PoolChange } from '@/types';

/**
 * A miner's pool audit trail, newest first: when, from which pool to which,
 * and who changed it from which IP address and browser.
 */
export default function PoolHistory({
    history,
}: {
    history: Paginated<PoolChange>;
}) {
    return (
        <section aria-labelledby="pool-history-heading" className="grid gap-4">
            <header className="flex items-center gap-2">
                <History className="size-4 text-muted-foreground" />
                <h2 id="pool-history-heading" className="font-semibold">
                    Pool history
                </h2>
                <span className="text-sm text-muted-foreground">
                    ({history.total})
                </span>
            </header>

            <ol className="divide-y divide-border overflow-hidden rounded-xl glass">
                {history.data.map((change) => (
                    <li
                        key={change.id}
                        className="grid gap-2 px-4 py-4 sm:px-5"
                    >
                        <div className="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                            <p className="text-sm font-medium">
                                {change.old_pool_url === null
                                    ? 'Added with this pool'
                                    : 'Pool changed'}
                            </p>
                            <time
                                dateTime={change.created_at}
                                className="text-xs text-muted-foreground"
                                suppressHydrationWarning
                            >
                                {formatDateTime(change.created_at)}
                            </time>
                        </div>

                        <div className="flex min-w-0 flex-col gap-1 font-mono text-xs sm:flex-row sm:items-center sm:gap-2 sm:text-sm">
                            {change.old_pool_url !== null && (
                                <>
                                    <span
                                        className="truncate text-muted-foreground line-through decoration-muted-foreground/50"
                                        title={change.old_pool_url}
                                    >
                                        <span className="sr-only">From </span>
                                        {change.old_pool_url}
                                    </span>
                                    <ArrowRight
                                        aria-hidden
                                        className="hidden size-3.5 shrink-0 text-copper sm:block"
                                    />
                                </>
                            )}
                            <span
                                className="truncate"
                                title={change.new_pool_url}
                            >
                                {change.old_pool_url !== null && (
                                    <span className="sr-only">To </span>
                                )}
                                {change.new_pool_url}
                            </span>
                        </div>

                        <p className="truncate text-xs text-muted-foreground">
                            By {change.changed_by}
                            {change.ip_address !== null && (
                                <>
                                    {' '}
                                    from{' '}
                                    <span className="font-mono">
                                        {change.ip_address}
                                    </span>
                                </>
                            )}
                            {change.user_agent !== null && (
                                <span title={change.user_agent}>
                                    {' · '}
                                    {change.user_agent}
                                </span>
                            )}
                        </p>
                    </li>
                ))}
            </ol>

            <PaginationNav page={history} label="Pool history pages" />
        </section>
    );
}
