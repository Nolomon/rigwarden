import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const COLUMNS = 6;
const ROWS = 4;

/**
 * A stylized ASIC hashboard: rows of chips joined by copper traces. On first
 * paint the chips wake in a diagonal wave (skipped for reduced motion).
 * Anything passed as children floats above the board.
 */
export function Hashboard({
    className,
    children,
}: {
    className?: string;
    children?: ReactNode;
}) {
    return (
        <div
            className={cn(
                'bg-traces relative isolate overflow-hidden rounded-xl p-6 ring-1 ring-board-line sm:p-8',
                className,
            )}
        >
            <div
                className="grid gap-5 sm:gap-7"
                style={{
                    gridTemplateColumns: `repeat(${COLUMNS}, minmax(0, 1fr))`,
                }}
                aria-hidden="true"
            >
                {Array.from({ length: COLUMNS * ROWS }, (_, index) => {
                    const row = Math.floor(index / COLUMNS);
                    const column = index % COLUMNS;

                    return (
                        <div
                            key={index}
                            className="relative aspect-square animate-chip-wake rounded-[3px] bg-board-raised ring-1 ring-board-line"
                            style={{
                                animationDelay: `${(row + column) * 90}ms`,
                            }}
                        >
                            <div className="absolute inset-[28%] rounded-[2px] ring-1 ring-copper/35" />
                        </div>
                    );
                })}
            </div>
            {children ? (
                <div className="absolute inset-0 flex items-end p-4 sm:items-center sm:justify-center sm:p-8">
                    {children}
                </div>
            ) : null}
        </div>
    );
}
