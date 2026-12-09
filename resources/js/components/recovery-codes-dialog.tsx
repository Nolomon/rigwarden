import { usePage } from '@inertiajs/react';
import { Check, Copy, Download } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { useClipboard } from '@/hooks/use-clipboard';

type Props = {
    codes: string[];
};

/**
 * Shows a new set of recovery codes, the only time they're shown. It stays
 * open until the user says they saved them. Give it a `key` that changes with
 * the codes, so a new set opens it again.
 */
export default function RecoveryCodesDialog({ codes }: Props) {
    const { auth, name: appName } = usePage().props;
    const [open, setOpen] = useState(true);
    const [saved, setSaved] = useState(false);
    const [copiedText, copy] = useClipboard();

    const codesText = codes.join('\n');
    const CopyIcon = copiedText === codesText ? Check : Copy;

    const download = () => {
        const text = [
            `${appName} recovery codes for ${auth.user.email}`,
            `Made on ${new Date().toLocaleDateString()}. Each code works once.`,
            '',
            codesText,
            '',
        ].join('\n');
        const url = URL.createObjectURL(
            new Blob([text], { type: 'text/plain' }),
        );
        const link = document.createElement('a');
        link.href = url;
        link.download = `${appName.toLowerCase()}-recovery-codes.txt`;
        link.click();
        URL.revokeObjectURL(url);
    };

    return (
        <Dialog open={open} onOpenChange={(next) => saved && setOpen(next)}>
            <DialogContent
                className="sm:max-w-lg [&>button.absolute]:hidden"
                onEscapeKeyDown={(event) => !saved && event.preventDefault()}
                onInteractOutside={(event) => event.preventDefault()}
            >
                <DialogHeader>
                    <DialogTitle>Save your recovery codes</DialogTitle>
                    <DialogDescription>
                        If you lose your phone, each code signs you in once.
                        This is the only time they're shown, so keep them
                        somewhere safe, like a password manager.
                    </DialogDescription>
                </DialogHeader>

                <ul
                    aria-label="Recovery codes"
                    className="grid gap-x-6 gap-y-1 rounded-lg bg-muted p-4 font-mono text-sm whitespace-nowrap sm:grid-cols-2"
                >
                    {codes.map((code) => (
                        <li key={code}>{code}</li>
                    ))}
                </ul>

                <div className="flex gap-2">
                    <Button variant="outline" onClick={download}>
                        <Download /> Download
                    </Button>
                    <Button variant="outline" onClick={() => copy(codesText)}>
                        <CopyIcon /> Copy
                    </Button>
                </div>

                <div className="flex items-center gap-3">
                    <Checkbox
                        id="recovery-codes-saved"
                        checked={saved}
                        onCheckedChange={(checked) =>
                            setSaved(checked === true)
                        }
                    />
                    <Label htmlFor="recovery-codes-saved">
                        I've saved these codes
                    </Label>
                </div>

                <DialogFooter>
                    <Button disabled={!saved} onClick={() => setOpen(false)}>
                        Done
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
