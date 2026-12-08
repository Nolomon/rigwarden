import type { SVGAttributes } from 'react';

/**
 * The Rigwarden mark: an ASIC chip seen from above, with pins on every side
 * and its die exposed. Inherits `currentColor` so it themes like text.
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
                fillRule="evenodd"
                d="M10 7h12a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H10a3 3 0 0 1-3-3V10a3 3 0 0 1 3-3Zm2.5 5.5v7h7v-7Zm2.25 2.25h2.5v2.5h-2.5Z"
            />
            <path d="M11 2h2v4h-2Zm4 0h2v4h-2Zm4 0h2v4h-2ZM11 26h2v4h-2Zm4 0h2v4h-2Zm4 0h2v4h-2ZM2 11h4v2H2Zm0 4h4v2H2Zm0 4h4v2H2Zm24-8h4v2h-4Zm0 4h4v2h-4Zm0 4h4v2h-4Z" />
        </svg>
    );
}
