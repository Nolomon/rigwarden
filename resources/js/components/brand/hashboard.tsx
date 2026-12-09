import { useEffect, useRef } from 'react';
import type { CSSProperties } from 'react';
import { cn } from '@/lib/utils';

const COLUMNS = 6;
const ROWS = 4;

/** Delay between neighboring diagonals, so the wave sweeps corner to corner. */
const WAVE_STEP_MS = 140;

/** How far the pointer's glow reaches, in chip widths (chip plus gap). */
const HEAT_RADIUS = 2.2;

/** The board's largest tilt toward the pointer, in degrees. */
const MAX_TILT = 6;

/** Delay per chip width as a click's glow ripples outward. */
const RIPPLE_STEP_MS = 70;

/** A trace between two chips stops halfway across the gap, where its neighbor's starts. */
const TO_NEIGHBOR = 'calc(var(--gap) / -2)';

/** A trace leaving the grid runs out to just inside the board's edge. */
const TO_EDGE = 'calc(var(--pad) * -1 + 0.625rem)';

/**
 * A stylized ASIC hashboard: rows of chips joined by copper traces. Each chip
 * draws the traces through its own center, so they connect chips at every
 * width, and the traces leaving the grid end in solder pads like the logo's.
 * A glow sweeps across the chips in a repeating diagonal wave; only its
 * opacity animates, so the loop stays on the compositor.
 *
 * With a mouse or trackpad, the board also follows the pointer: chips near it
 * light up, the board tilts toward it, and a click sends a glow rippling out
 * from the chip under it. Touch screens keep the wave alone, and
 * reduced-motion users see a still board.
 */
export function Hashboard({ className }: { className?: string }) {
    const boardRef = useRef<HTMLDivElement>(null);
    const chipRefs = useRef<HTMLDivElement[]>([]);

    useEffect(() => followPointer(boardRef.current, chipRefs.current), []);

    return (
        <div
            ref={boardRef}
            className={cn(
                'group/board rounded-[1.375rem] glass p-(--pad) transition-transform duration-300 ease-out [--gap:1.25rem] [--pad:1.5rem] sm:[--gap:1.75rem] sm:[--pad:2rem]',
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
                            <div
                                ref={(chip) => {
                                    if (chip) {
                                        chipRefs.current[index] = chip;
                                    }
                                }}
                                className="relative size-full rounded-lg bg-background bg-linear-135 from-(--glass-from) to-(--glass-to) ring-1 ring-(--glass-border)"
                            >
                                <span className="absolute inset-0 transition-opacity duration-500 group-data-engaged/board:opacity-20">
                                    <span
                                        className="absolute inset-0 animate-chip-pulse rounded-lg chip-glow opacity-0 motion-reduce:animate-none"
                                        style={{
                                            animationDelay: `${(row + column) * WAVE_STEP_MS}ms`,
                                        }}
                                    />
                                </span>
                                <span
                                    className="absolute inset-0 rounded-lg chip-glow transition-opacity duration-150"
                                    style={{ opacity: 'var(--heat, 0)' }}
                                />
                                <span
                                    data-ripple
                                    className="absolute inset-0 rounded-lg chip-glow opacity-0"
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

/**
 * Light the chips near the pointer, tilt the board toward it, and ripple a
 * glow out from a clicked chip. Does nothing on touch screens or with reduced
 * motion. Returns a cleanup function.
 */
function followPointer(
    board: HTMLDivElement | null,
    chips: HTMLDivElement[],
): (() => void) | undefined {
    const canFollow = window.matchMedia(
        '(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)',
    ).matches;

    if (!board || !canFollow) {
        return undefined;
    }

    let frame = 0;
    let centers: { x: number; y: number }[] = [];
    let pitch = 1;

    /** Chip centers relative to the board, measured untilted. */
    const measure = () => {
        const boardBox = board.getBoundingClientRect();
        centers = chips.map((chip) => {
            const box = chip.getBoundingClientRect();

            return {
                x: box.left - boardBox.left + box.width / 2,
                y: box.top - boardBox.top + box.height / 2,
            };
        });
        pitch = centers.length > 1 ? centers[1].x - centers[0].x : 1;
    };

    const onEnter = () => {
        board.style.transform = '';
        measure();
        board.dataset.engaged = '';
    };

    const onMove = (event: PointerEvent) => {
        if (centers.length === 0) {
            onEnter();
        }

        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(() => {
            const box = board.getBoundingClientRect();
            const x = event.clientX - box.left;
            const y = event.clientY - box.top;

            centers.forEach((center, index) => {
                const distance = Math.hypot(center.x - x, center.y - y) / pitch;
                const heat = Math.max(0, 1 - distance / HEAT_RADIUS) ** 2;
                chips[index].style.setProperty('--heat', heat.toFixed(3));
            });

            const towardX = (x / box.width) * 2 - 1;
            const towardY = (y / box.height) * 2 - 1;
            board.style.transform = `perspective(1000px) rotateX(${(-towardY * MAX_TILT).toFixed(2)}deg) rotateY(${(towardX * MAX_TILT).toFixed(2)}deg)`;
        });
    };

    const onLeave = () => {
        cancelAnimationFrame(frame);
        chips.forEach((chip) => chip.style.setProperty('--heat', '0'));
        board.style.transform = '';
        delete board.dataset.engaged;
    };

    const onDown = (event: PointerEvent) => {
        if (centers.length === 0) {
            onEnter();
        }

        const box = board.getBoundingClientRect();
        const x = event.clientX - box.left;
        const y = event.clientY - box.top;
        const distances = centers.map(
            (center) => Math.hypot(center.x - x, center.y - y) / pitch,
        );
        const nearest = distances.indexOf(Math.min(...distances));

        chips.forEach((chip, index) => {
            const fromClicked =
                Math.hypot(
                    centers[index].x - centers[nearest].x,
                    centers[index].y - centers[nearest].y,
                ) / pitch;
            chip.querySelector('[data-ripple]')?.animate(
                [{ opacity: 0 }, { opacity: 1, offset: 0.3 }, { opacity: 0 }],
                {
                    duration: 650,
                    delay: fromClicked * RIPPLE_STEP_MS,
                    easing: 'ease-out',
                },
            );
        });
    };

    board.addEventListener('pointerenter', onEnter);
    board.addEventListener('pointermove', onMove);
    board.addEventListener('pointerleave', onLeave);
    board.addEventListener('pointerdown', onDown);

    return () => {
        cancelAnimationFrame(frame);
        board.removeEventListener('pointerenter', onEnter);
        board.removeEventListener('pointermove', onMove);
        board.removeEventListener('pointerleave', onLeave);
        board.removeEventListener('pointerdown', onDown);
    };
}
