<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Users\RemoveUserAvatar;
use App\Actions\Users\UpdateUserAvatar;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AvatarUpdateRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AvatarController extends Controller
{
    /**
     * Serve the signed-in user's avatar from the private disk.
     *
     * The file is always a WebP this app encoded, and it is sent as exactly
     * that: no sniffing, no inline scripts even if opened directly, and no
     * shared caches.
     */
    public function show(#[CurrentUser] User $user): StreamedResponse
    {
        $path = $user->avatar_path;

        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'avatar.webp', [
            'Content-Type' => 'image/webp',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /**
     * Upload a new avatar or replace the current one.
     */
    public function update(AvatarUpdateRequest $request, UpdateUserAvatar $updateUserAvatar, #[CurrentUser] User $user): RedirectResponse
    {
        $upload = $request->file('avatar');
        abort_unless($upload instanceof UploadedFile, 422);

        $updateUserAvatar->handle($user, $upload);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile picture updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Remove the user's avatar.
     */
    public function destroy(RemoveUserAvatar $removeUserAvatar, #[CurrentUser] User $user): RedirectResponse
    {
        $removeUserAvatar->handle($user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile picture removed.')]);

        return to_route('profile.edit');
    }
}
