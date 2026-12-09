import { Form } from '@inertiajs/react';
import { LockKeyhole, RefreshCw } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { regenerateRecoveryCodes } from '@/routes/two-factor';

/** Below this many codes, the card suggests making a new set. */
const LOW_CODE_COUNT = 3;

type Props = {
    codesLeft: number;
};

/**
 * How many recovery codes the user has left, and a way to make a new set.
 * The codes themselves are shown only once, in RecoveryCodesDialog.
 */
export default function TwoFactorRecoveryCodes({ codesLeft }: Props) {
    return (
        <Card className="w-full">
            <CardHeader>
                <CardTitle className="flex gap-3">
                    <LockKeyhole className="size-4" aria-hidden="true" />
                    Recovery codes
                </CardTitle>
                <CardDescription>
                    If you lose your phone, each code signs you in once in place
                    of an authenticator code.
                </CardDescription>
            </CardHeader>
            <CardContent className="flex flex-col gap-4">
                <p
                    className={
                        codesLeft <= LOW_CODE_COUNT
                            ? 'text-sm font-medium text-destructive'
                            : 'text-sm'
                    }
                >
                    {codesLeft === 0
                        ? 'You have no recovery codes left. Make new ones so you can still sign in without your phone.'
                        : `${codesLeft} ${codesLeft === 1 ? 'code' : 'codes'} left.`}
                </p>

                <Form
                    {...regenerateRecoveryCodes.form()}
                    options={{ preserveScroll: true }}
                    className="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4"
                >
                    {({ processing }) => (
                        <>
                            <Button
                                variant="secondary"
                                type="submit"
                                className="w-fit"
                                disabled={processing}
                                aria-describedby="regenerate-warning"
                            >
                                <RefreshCw /> Make new codes
                            </Button>
                            <p
                                id="regenerate-warning"
                                className="text-xs text-muted-foreground"
                            >
                                Your current codes stop working.
                            </p>
                        </>
                    )}
                </Form>
            </CardContent>
        </Card>
    );
}
