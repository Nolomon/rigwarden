// Components
import { Form, Head, usePage } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

/**
 * Signing up signs the user in, and every page behind `verified` sends them
 * here until they open the link. Naming the account makes it clear why there
 * is a session to log out of.
 */
export default function VerifyEmail({ status }: { status?: string }) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Verify your email" />

            {status === 'verification-link-sent' && (
                <div className="mb-4 text-center text-sm font-medium text-success">
                    We sent a new link to {auth.user.email}.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <Button
                            disabled={processing}
                            variant="secondary"
                            className="w-full"
                        >
                            {processing && <Spinner />}
                            Resend the link
                        </Button>

                        <p className="text-sm text-muted-foreground">
                            Signed in as{' '}
                            <span className="font-medium text-foreground">
                                {auth.user.email}
                            </span>
                            . <TextLink href={logout()}>Log out</TextLink>
                        </p>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Check your inbox',
    description:
        'We emailed you a link to verify your address. Open it to finish setting up your account.',
};
