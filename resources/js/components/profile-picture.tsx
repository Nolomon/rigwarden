import { Form, usePage } from '@inertiajs/react';
import { Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import AvatarController from '@/actions/App/Http/Controllers/Settings/AvatarController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import { useInitials } from '@/hooks/use-initials';

/**
 * The server's limit (AvatarUpdateRequest), checked here first: the web
 * server refuses a much larger file before the app can explain why.
 */
const MAX_AVATAR_BYTES = 2 * 1024 * 1024;
const TOO_LARGE_MESSAGE = 'The profile picture must be at most 2 MB.';

/**
 * Upload, replace, or remove the profile picture. Choosing a file uploads it
 * straight away; the server re-encodes it to a 512×512 WebP.
 */
export default function ProfilePicture() {
    const { auth, errors } = usePage().props;
    const getInitials = useInitials();
    const fileInput = useRef<HTMLInputElement>(null);
    const hasAvatar = auth.user.avatar !== null;
    const [sizeError, setSizeError] = useState<string>();

    return (
        <div className="space-y-6">
            <Heading
                variant="small"
                title="Profile picture"
                description="A JPEG, PNG, or WebP image up to 2 MB. It is cropped to a square."
            />

            <div className="space-y-3">
                <div className="flex flex-wrap items-center gap-4">
                    <Avatar className="size-16 overflow-hidden rounded-full">
                        <AvatarImage
                            src={auth.user.avatar ?? undefined}
                            alt={auth.user.name}
                        />
                        <AvatarFallback className="rounded-full tile-copper font-display text-lg">
                            {getInitials(auth.user.name)}
                        </AvatarFallback>
                    </Avatar>

                    <Form
                        {...AvatarController.update.form()}
                        options={{ preserveScroll: true }}
                        resetOnSuccess
                        resetOnError
                        className="contents"
                    >
                        {({ processing }) => (
                            <>
                                <input
                                    ref={fileInput}
                                    id="avatar"
                                    type="file"
                                    name="avatar"
                                    accept="image/jpeg,image/png,image/webp"
                                    className="sr-only"
                                    tabIndex={-1}
                                    aria-label="Profile picture file"
                                    onChange={(event) => {
                                        const input = event.currentTarget;
                                        const file = input.files?.[0];

                                        if (!file) {
                                            return;
                                        }

                                        if (file.size > MAX_AVATAR_BYTES) {
                                            setSizeError(TOO_LARGE_MESSAGE);
                                            input.value = '';

                                            return;
                                        }

                                        setSizeError(undefined);
                                        input.form?.requestSubmit();
                                    }}
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={processing}
                                    onClick={() => fileInput.current?.click()}
                                >
                                    <Upload />
                                    {hasAvatar
                                        ? 'Replace picture'
                                        : 'Upload picture'}
                                </Button>
                            </>
                        )}
                    </Form>

                    {hasAvatar && (
                        <Form
                            {...AvatarController.destroy.form()}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setSizeError(undefined)}
                        >
                            {({ processing }) => (
                                <Button
                                    type="submit"
                                    variant="ghost"
                                    disabled={processing}
                                >
                                    <Trash2 />
                                    Remove
                                </Button>
                            )}
                        </Form>
                    )}
                </div>

                <InputError message={sizeError ?? errors.avatar} />
            </div>
        </div>
    );
}
