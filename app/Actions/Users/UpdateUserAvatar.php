<?php

namespace App\Actions\Users;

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
     */
    public function handle(User $user, UploadedFile $upload): void
    {
        try {
            $webp = $this->reencoder->toSquareWebp($upload->getRealPath());
        } catch (RuntimeException) {
            throw ValidationException::withMessages([
                'avatar' => __('The profile picture could not be read as an image.'),
            ]);
        }

        $path = 'avatars/'.Str::random(40).'.webp';
        Storage::disk('local')->put($path, $webp);

        $previous = $user->avatar_path;
        $user->avatar_path = $path;
        $user->save();

        if ($previous !== null) {
            Storage::disk('local')->delete($previous);
        }
    }
}
