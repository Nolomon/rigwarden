<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

class RemoveUserAvatar
{
    /**
     * Delete the user's avatar file and forget it.
     */
    public function handle(User $user): void
    {
        $path = $user->avatar_path;

        if ($path === null) {
            return;
        }

        $user->avatar_path = null;
        $user->save();

        Storage::disk('local')->delete($path);
    }
}
