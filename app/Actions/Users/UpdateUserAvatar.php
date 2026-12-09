<?php

namespace App\Actions\Users;

use App\Exceptions\UnreadableImage;
use App\Models\User;
use App\Support\ImageReencoder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UpdateUserAvatar
{
    public function __construct(private ImageReencoder $reencoder) {}

    /**
     * Store a re-encoded copy of the upload as the user's avatar, under a
     * random name on the private disk, and delete the one it replaces.
     *
     * @throws ValidationException when the image can't be decoded
     * @throws RuntimeException when the server can't re-encode or store it
     */
    public function handle(User $user, UploadedFile $upload): void
    {
        try {
            $webp = $this->reencoder->toSquareWebp($upload->getRealPath());
        } catch (UnreadableImage) {
            throw ValidationException::withMessages([
                'avatar' => __('The profile picture could not be read as an image.'),
            ]);
        }

        $path = 'avatars/'.Str::random(40).'.webp';

        // The disk doesn't throw, so a failed write must stop here, before
        // the user points at a missing file and loses the current one.
        if (! Storage::disk('local')->put($path, $webp)) {
            throw new RuntimeException('The profile picture could not be stored.');
        }

        $previous = $user->avatar_path;
        $user->avatar_path = $path;
        $user->save();

        if ($previous !== null) {
            Storage::disk('local')->delete($previous);
        }
    }
}
