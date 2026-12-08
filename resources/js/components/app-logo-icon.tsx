import type { SVGAttributes } from 'react';

/**
 * The Rigwarden mark: a hash sign drawn as copper circuit traces, each trace
 * ending in a solder pad. Mining is hashing, and the traces tie it to the
 * hashboard. Inherits `currentColor` so it themes like text. Keep
 * public/favicon.svg in step with it.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 32 32"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
        >
            <path
                d="M5 12h22M5 20h22M14 5l-4 22M22 5l-4 22"
                fill="none"
                stroke="currentColor"
                strokeWidth="2.5"
            />
            <g fill="currentColor">
                <circle cx="5" cy="12" r="2.4" />
                <circle cx="27" cy="12" r="2.4" />
                <circle cx="5" cy="20" r="2.4" />
                <circle cx="27" cy="20" r="2.4" />
                <circle cx="14" cy="5" r="2.4" />
                <circle cx="22" cy="5" r="2.4" />
                <circle cx="10" cy="27" r="2.4" />
                <circle cx="18" cy="27" r="2.4" />
            </g>
        </svg>
    );
}
