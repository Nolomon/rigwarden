import { Form } from '@inertiajs/react';
import { Pencil } from 'lucide-react';
import { useState } from 'react';
import MinerPoolController from '@/actions/App/Http/Controllers/MinerPoolController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Miner } from '@/types';

/**
 * The miner's one editable setting. Every change lands in its pool history.
 */
export default function ChangePoolDialog({ miner }: { miner: Miner }) {
    const [open, setOpen] = useState(false);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <Pencil />
                    Change pool
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Change pool</DialogTitle>
                <DialogDescription>
                    Point {miner.name} at another pool. The change is added to
                    its pool history with your IP address and browser.
                </DialogDescription>

                <Form
                    {...MinerPoolController.update.form(miner.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="pool_url">New pool URL</Label>
                                <Input
                                    id="pool_url"
                                    name="pool_url"
                                    required
                                    maxLength={255}
                                    autoComplete="off"
                                    spellCheck={false}
                                    defaultValue={miner.pool_url}
                                    className="font-mono"
                                    aria-describedby="pool_url_hint"
                                    aria-invalid={!!errors.pool_url}
                                />
                                <p
                                    id="pool_url_hint"
                                    className="text-xs text-muted-foreground"
                                >
                                    stratum+tcp:// or stratum+ssl://, then the
                                    host and port. No user name, password, or
                                    path.
                                </p>
                                <InputError message={errors.pool_url} />
                            </div>

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="ghost">Cancel</Button>
                                </DialogClose>
                                <Button type="submit" disabled={processing}>
                                    Change pool
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
