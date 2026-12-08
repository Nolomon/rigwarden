import { cn } from '@/lib/utils';

const COLUMNS = 6;
const ROWS = 4;

/** Delay between neighboring diagonals, so the wave sweeps corner to corner. */
const WAVE_STEP_MS = 140;

/**
 * A stylized ASIC hashboard: rows of chips joined by copper traces. A glow
 * sweeps across the chips in a repeating diagonal wave, like a board hashing.
 * Only the glow layer's opacity animates, so the loop stays on the compositor.
 * Reduced-motion users see a still board.
 */
export function Hashboard({ className }: { className?: string }) {
    return (
        <div
            className={cn(
                'bg-traces rounded-xl p-6 ring-1 ring-board-line sm:p-8',
                className,
            )}
            aria-hidden="true"
        >
            <div
                className="grid gap-5 sm:gap-7"
                style={{
                    gridTemplateColumns: `repeat(${COLUMNS}, minmax(0, 1fr))`,
                }}
            >
                {Array.from({ length: COLUMNS * ROWS }, (_, index) => {
                    const row = Math.floor(index / COLUMNS);
                    const column = index % COLUMNS;

                    return (
                        <div
                            key={index}
                            className="relative aspect-square rounded-[3px] bg-board-raised ring-1 ring-board-line"
                        >
                            <span
                                className="absolute inset-0 animate-chip-pulse rounded-[3px] chip-glow opacity-0 motion-reduce:animate-none"
                                style={{
                                    animationDelay: `${(row + column) * WAVE_STEP_MS}ms`,
                                }}
                            />
                            <div className="absolute inset-[28%] rounded-[2px] ring-1 ring-copper/35" />
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
