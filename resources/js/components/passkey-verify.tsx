import type { UrlMethodPair } from '@inertiajs/core';
import { router } from '@inertiajs/react';
import { usePasskeyVerify } from '@laravel/passkeys/react';
import { KeyRound } from 'lucide-react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { passkeyErrorMessage } from '@/lib/passkeys';

type Props = {
    routes?: {
        options: UrlMethodPair;
        submit: UrlMethodPair;
    };
    label?: string;
    loadingLabel?: string;
    separator?: string;
};

export default function PasskeyVerify({
    routes,
    label,
    loadingLabel,
    separator,
}: Props = {}) {
    const { verify, isLoading, error, errorInstance, isSupported } =
        usePasskeyVerify({
            ...(routes && {
                routes: {
                    options: routes.options.url,
                    submit: routes.submit.url,
                },
            }),
            onSuccess: (response) => {
                router.visit(response.redirect ?? '/dashboard');
            },
        });

    const message = passkeyErrorMessage(error, errorInstance);

    if (!isSupported) {
        return null;
    }

    return (
        <>
            <div className="grid gap-2">
                <Button
                    type="button"
                    variant="outline"
                    className="w-full"
                    onClick={verify}
                    disabled={isLoading}
                >
                    {isLoading ? <Spinner /> : <KeyRound className="h-4 w-4" />}
                    {isLoading
                        ? (loadingLabel ?? 'Authenticating...')
                        : (label ?? 'Sign in with a passkey')}
                </Button>
                {message && (
                    <InputError message={message} className="text-center" />
                )}
            </div>

            <div className="my-6 flex items-center gap-3 text-xs text-muted-foreground uppercase">
                <Separator className="flex-1" />
                <span>{separator ?? 'Or continue with email'}</span>
                <Separator className="flex-1" />
            </div>
        </>
    );
}
