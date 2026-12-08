import type { CSSProperties } from 'react';
import { cn } from '@/lib/utils';

const COLUMNS = 6;
const ROWS = 4;

/** Delay between neighboring diagonals, so the wave sweeps corner to corner. */
const WAVE_STEP_MS = 140;

/** A trace between two chips stops halfway across the gap, where its neighbor's starts. */
const TO_NEIGHBOR = 'calc(var(--gap) / -2)';

/** A trace leaving the grid runs out to just inside the board's edge. */
const TO_EDGE = 'calc(var(--pad) * -1 + 0.625rem)';

/**
 * A stylized ASIC hashboard: rows of chips joined by copper traces. Each chip
 * draws the traces through its own center, so they connect chips at every
 * width, and the traces leaving the grid end in solder pads like the logo's.
 * A glow sweeps across the chips in a repeating diagonal wave; only its
 * opacity animates, so the loop stays on the compositor. Reduced-motion users
 * see a still board.
 */
export function Hashboard({ className }: { className?: string }) {
    return (
        <div
            className={cn(
                'rounded-[1.375rem] glass p-(--pad) [--gap:1.25rem] [--pad:1.5rem] sm:[--gap:1.75rem] sm:[--pad:2rem]',
                className,
            )}
            aria-hidden="true"
        >
            <div
                className="grid gap-(--gap)"
                style={{
                    gridTemplateColumns: `repeat(${COLUMNS}, minmax(0, 1fr))`,
                }}
            >
                {Array.from({ length: COLUMNS * ROWS }, (_, index) => {
                    const row = Math.floor(index / COLUMNS);
                    const column = index % COLUMNS;
                    const left = column === 0 ? TO_EDGE : TO_NEIGHBOR;
                    const right =
                        column === COLUMNS - 1 ? TO_EDGE : TO_NEIGHBOR;
                    const top = row === 0 ? TO_EDGE : TO_NEIGHBOR;
                    const bottom = row === ROWS - 1 ? TO_EDGE : TO_NEIGHBOR;

                    return (
                        <div key={index} className="relative aspect-square">
                            <span
                                className="absolute top-1/2 h-0.5 -translate-y-1/2 bg-copper/20"
                                style={{ left, right }}
                            />
                            <span
                                className="absolute left-1/2 w-0.5 -translate-x-1/2 bg-copper/20"
                                style={{ top, bottom }}
                            />
                            {column === 0 ? (
                                <SolderPad style={{ left, top: '50%' }} />
                            ) : null}
                            {column === COLUMNS - 1 ? (
                                <SolderPad
                                    style={{
                                        left: `calc(100% - ${right})`,
                                        top: '50%',
                                    }}
                                />
                            ) : null}
                            {row === 0 ? (
                                <SolderPad style={{ left: '50%', top }} />
                            ) : null}
                            {row === ROWS - 1 ? (
                                <SolderPad
                                    style={{
                                        left: '50%',
                                        top: `calc(100% - ${bottom})`,
                                    }}
                                />
                            ) : null}
                            <div className="relative size-full rounded-lg bg-background bg-linear-135 from-(--glass-from) to-(--glass-to) ring-1 ring-(--glass-border)">
                                <span
                                    className="absolute inset-0 animate-chip-pulse rounded-lg chip-glow opacity-0 motion-reduce:animate-none"
                                    style={{
                                        animationDelay: `${(row + column) * WAVE_STEP_MS}ms`,
                                    }}
                                />
                                <div className="absolute inset-[30%] rounded-[3px] ring-1 ring-copper/35" />
                            </div>
                        </div>
                    );
                })}
            </div>
        </div>
    );
}

/** A solder pad centered on the given point, where a trace leaves the grid. */
function SolderPad({ style }: { style: CSSProperties }) {
    return (
        <span
            className="absolute size-1.5 -translate-1/2 rounded-full bg-copper/45"
            style={style}
        />
    );
}
