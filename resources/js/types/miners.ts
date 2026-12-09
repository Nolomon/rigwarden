/**
 * A miner as MinerController::minerProps shares it.
 */
export type Miner = {
    id: number;
    name: string;
    ip_address: string;
    pool_url: string;
    worker_name: string;
};

/**
 * One audit row from a miner's pool history. old_pool_url is null for the
 * pool the miner was added with.
 */
export type PoolChange = {
    id: number;
    old_pool_url: string | null;
    new_pool_url: string;
    changed_by: string;
    ip_address: string | null;
    user_agent: string | null;
    created_at: string;
};

/**
 * A recent pool change across the whole fleet, as the dashboard lists it.
 */
export type FleetPoolChange = {
    id: number;
    miner: Pick<Miner, 'id' | 'name'>;
    old_pool_url: string | null;
    new_pool_url: string;
    created_at: string;
};

/**
 * Laravel's length-aware paginator, serialized.
 */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    prev_page_url: string | null;
    next_page_url: string | null;
};
