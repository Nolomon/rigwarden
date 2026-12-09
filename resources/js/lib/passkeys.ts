import { InvalidDomainError } from '@laravel/passkeys';
import type { PasskeyError } from '@laravel/passkeys';

/**
 * The passkey error to show the user. Browsers refuse passkeys on an IP
 * address or a mismatched domain, and the library's message for that is a
 * local-development tip, so outside development it gets a neutral one.
 */
export function passkeyErrorMessage(
    error: string | null,
    errorInstance: PasskeyError | null,
): string | null {
    if (errorInstance instanceof InvalidDomainError && !import.meta.env.DEV) {
        return "Passkeys aren't available on this site right now.";
    }

    return error;
}
