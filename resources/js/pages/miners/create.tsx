import { Form, Head, Link } from '@inertiajs/react';
import MinerController from '@/actions/App/Http/Controllers/MinerController';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { create, index } from '@/routes/miners';

export default function CreateMiner() {
    return (
        <>
            <Head title="Add miner" />
            <div className="flex flex-1 flex-col gap-6 p-4 sm:p-6">
                <header>
                    <h1 className="text-2xl font-semibold tracking-tight">
                        Add miner
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        The pool you enter here is the first entry in the
                        miner's pool history.
                    </p>
                </header>

                <Form
                    {...MinerController.store.form()}
                    className="grid max-w-xl gap-6 rounded-xl glass p-5 sm:p-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Name</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    required
                                    maxLength={100}
                                    autoFocus
                                    autoComplete="off"
                                    placeholder="rig-01"
                                    aria-invalid={!!errors.name}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="ip_address">IP address</Label>
                                <Input
                                    id="ip_address"
                                    name="ip_address"
                                    required
                                    autoComplete="off"
                                    spellCheck={false}
                                    placeholder="192.168.1.20"
                                    className="font-mono"
                                    aria-invalid={!!errors.ip_address}
                                />
                                <InputError message={errors.ip_address} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="pool_url">Pool URL</Label>
                                <Input
                                    id="pool_url"
                                    name="pool_url"
                                    required
                                    maxLength={255}
                                    autoComplete="off"
                                    spellCheck={false}
                                    placeholder="stratum+tcp://pool.example.com:3333"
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

                            <div className="grid gap-2">
                                <Label htmlFor="worker_name">Worker name</Label>
                                <Input
                                    id="worker_name"
                                    name="worker_name"
                                    required
                                    maxLength={100}
                                    autoComplete="off"
                                    spellCheck={false}
                                    placeholder="account.rig01"
                                    className="font-mono"
                                    aria-invalid={!!errors.worker_name}
                                />
                                <InputError message={errors.worker_name} />
                            </div>

                            <div className="flex items-center justify-end gap-2">
                                <Button variant="ghost" asChild>
                                    <Link href={index()}>Cancel</Link>
                                </Button>
                                <Button type="submit" disabled={processing}>
                                    Add miner
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

CreateMiner.layout = {
    breadcrumbs: [
        { title: 'Miners', href: index() },
        { title: 'Add miner', href: create() },
    ],
};
