# Part 2: Code review

The task's code, as given:

```php
public function updatePool(Request $request, $minerId)
{
    $miner = Miner::find($minerId);
    $miner->pool_url = $request->pool_url;
    $miner->worker = $request->worker;
    $miner->save();
    return back();
}

public function avatar(Request $request)
{
    $file = $request->file('avatar');
    $file->move(public_path('uploads'), $file->getClientOriginalName());
    return back();
}
```

## Problems in `updatePool`

| #   | Problem                                                                                                                     | Effect                                                                                                                                                                                                              |
| --- | --------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | No ownership check: any miner ID is loaded and changed.                                                                     | Any signed-in user can point someone else's miners at their own pool and take that fleet's hashrate, and its payouts, by counting up IDs. This is the worst bug here.                                               |
| 2   | `Miner::find()` returns `null` for an unknown ID, and the next line reads a property of `null`.                             | An unknown ID crashes with a 500 instead of a 404. With `APP_DEBUG` on, the error page shows code and environment details.                                                                                          |
| 3   | `pool_url` isn't validated.                                                                                                 | Anything can be stored: an `http://` URL, a pool with credentials in it, megabytes of text, or HTML that becomes stored XSS wherever the value is shown without escaping. Miners pointed at a bad URL stop earning. |
| 4   | A missing `pool_url` is saved as `null`.                                                                                    | A request without the field either wipes the pool (the miner stops) or breaks a `NOT NULL` column with a 500.                                                                                                       |
| 5   | The pool endpoint also changes `worker`, unvalidated.                                                                       | The method does more than its name says. On most pools the worker name says which account gets paid, so this changes who gets paid too, and nothing records it.                                                     |
| 6   | No audit log.                                                                                                               | The task requires one. Without it, nobody can tell who repointed a miner, when, from where, or what the pool was before.                                                                                            |
| 7   | No transaction or row lock.                                                                                                 | Once an audit row is added, a crash between the two writes leaves a change with no record, or a record with no change. Two changes at once both read the same "old" pool, so the log lies about one of them.        |
| 8   | No rate limit.                                                                                                              | A stolen session or a script can repoint a whole fleet in seconds.                                                                                                                                                  |
| 9   | Reading `$request->pool_url` takes the value from the query string as well as the body, and the route's method isn't shown. | If the route is a `GET`, there's no CSRF protection, so a link or an image tag on another site can change a miner.                                                                                                  |
| 10  | A change to the pool the miner already uses is saved like any other.                                                        | The history fills with "changes" that changed nothing.                                                                                                                                                              |
| 11  | `$minerId` has no type, and there is no return type.                                                                        | Any string reaches the query. The method's contract is unclear and static analysis can't check it.                                                                                                                  |
| 12  | `back()` goes wherever the `Referer` header or the session says, and the response says nothing.                             | The user isn't told whether the change worked, and where they land depends on the client.                                                                                                                           |

## Problems in `avatar`

| #   | Problem                                                                                               | Effect                                                                                                                                                                              |
| --- | ----------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1   | The file goes into `public/uploads`, inside the web root, where the web server serves and may run it. | Upload `shell.php` and open `/uploads/shell.php`: remote code execution and full control of the server. With Apache, an uploaded `.htaccess` can make even `.jpg` files run as PHP. |
| 2   | The client's file name is used as is.                                                                 | The attacker picks the extension (`.php`, `.phtml`, `.html`, `.svg`). Two users who upload `avatar.jpg` overwrite each other, and a file named like an existing one replaces it.    |
| 3   | Nothing is validated: no `required`, type or size check.                                              | A request without a file crashes on `null->move()`. Any file type is accepted, and any size fills the disk.                                                                         |
| 4   | An HTML or SVG file is served from the app's own origin.                                              | Stored XSS: a script in it runs as the app, with the victim's session.                                                                                                              |
| 5   | Checking the extension or MIME type alone wouldn't be enough.                                         | Both come from the client. A real image can also carry PHP code in its metadata (a polyglot), which survives any check that only reads the header.                                  |
| 6   | The file isn't linked to the user.                                                                    | The app can't find the picture again, replacing one leaves the old file behind forever, and deleting the account leaves the user's photo online.                                    |
| 7   | Everything in `public/uploads` is public, under a guessable name.                                     | Anyone can download every user's picture, including the GPS location and camera details in a phone photo's EXIF.                                                                    |
| 8   | No rate limit, and `move()` can throw.                                                                | Repeated uploads fill the disk, and a failed write is an unhandled 500.                                                                                                             |

## Fixed version

These are excerpts from the app's real code, not a separate rewrite. `tests/Unit/CodeReviewDocTest.php` fails if any of them stops matching the file it names. The fix splits each method the usual Laravel way: the route applies authentication, the rate limit and the policy; a Form Request validates; the controller calls one action; the action does the work.

### Changing a miner's pool

The routes: signed-in, verified users only, `PATCH` (so CSRF applies), the miner bound by a numeric ID, rate-limited, and authorized by the policy before the controller runs. It fixes problems 1, 2, 8, 9 and 11.

```php
// routes/web.php
    Route::patch('miners/{miner}/pool', [MinerPoolController::class, 'update'])
        ->whereNumber('miner')
        ->middleware('throttle:pool-changes')
        ->can('update', 'miner')
        ->name('miners.pool.update');
```

The rate limit counts per user, so a stolen session can't repoint a fleet, and per IP address, so one client can't do it across many accounts:

```php
// app/Providers/AppServiceProvider.php
        RateLimiter::for('pool-changes', fn (Request $request): array => [
            Limit::perMinute(10)->by('user:'.$request->user()?->id)->response($tooManyPoolChanges),
            Limit::perMinute(30)->by('ip:'.$request->ip())->response($tooManyPoolChanges),
        ]);
```

The policy answers 404 for someone else's miner, so IDs can't be probed (problem 1):

```php
// app/Policies/MinerPolicy.php
    private function owns(User $user, Miner $miner): Response
    {
        return $miner->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
```

The Form Request accepts only `pool_url`, requires it, and checks it with the `PoolUrl` rule: `stratum+tcp://` or `stratum+ssl://`, a valid host name or IP, an explicit port, and no credentials, path, query or fragment (problems 3, 4 and 5). A "change" to the current pool is refused (problem 10):

```php
// app/Concerns/PoolUrlValidationRules.php
    protected function poolUrlRules(): array
    {
        return ['required', 'string', 'max:255', new PoolUrl];
    }
```

```php
// app/Http/Requests/Miners/UpdateMinerPoolRequest.php
    public function rules(): array
    {
        return [
            'pool_url' => $this->poolUrlRules(),
        ];
    }
```

The controller only reads validated input and says what happened (problem 12):

```php
// app/Http/Controllers/MinerPoolController.php
    public function update(UpdateMinerPoolRequest $request, Miner $miner, ChangeMinerPool $changeMinerPool, #[CurrentUser] User $user): RedirectResponse
    {
        $changed = $changeMinerPool->handle(
            $miner,
            $request->string('pool_url')->toString(),
            $user,
            $request->ip(),
            $request->userAgent(),
        );

        // Unchanged only when a concurrent request set the same pool first.
        Inertia::flash('toast', $changed
            ? ['type' => 'success', 'message' => __('Pool changed.')]
            : ['type' => 'info', 'message' => __('The miner already uses this pool.')]);

        return to_route('miners.show', $miner);
    }
```

`ChangeMinerPool` is the only code that sets a pool URL. It locks the miner's row, saves the new pool, and writes the audit row (user, time, old value, new value, IP and user agent) in one transaction (problems 6 and 7). The audit table has no update or delete path.

```php
// app/Actions/Miners/ChangeMinerPool.php
        return DB::transaction(function () use ($miner, $poolUrl, $actor, $ipAddress, $userAgent): bool {
            $oldPoolUrl = null;

            if ($miner->exists) {
                // Read the current pool under a row lock, so two concurrent
                // changes each record the value the other one replaced.
                $oldPoolUrl = Miner::query()->lockForUpdate()->findOrFail($miner->id)->pool_url;

                if ($oldPoolUrl === $poolUrl) {
                    return false;
                }

                // Start from the stored pool, so save() writes the new one
                // even when the caller's copy of the miner is stale.
                $miner->pool_url = $oldPoolUrl;
                $miner->syncOriginalAttribute('pool_url');
            }

            $miner->pool_url = $poolUrl;
            $miner->save();

            $change = new PoolChange([
                'old_pool_url' => $oldPoolUrl,
                'new_pool_url' => $poolUrl,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent === null ? null : $this->storableUserAgent($userAgent),
            ]);
            $change->user()->associate($actor);
            $miner->poolChanges()->save($change);

            return true;
        });
```

The worker name is not part of a pool change. It is set, and validated by the `WorkerName` rule, when the miner is added. Changing it later would need its own validated field and its own audit entry, because it decides who gets paid.

### Uploading a profile picture

The route requires a signed-in user and is rate-limited, because every upload is decoded and re-encoded:

```php
// routes/settings.php
    Route::post('settings/avatar', [AvatarController::class, 'update'])
        ->middleware('throttle:avatar-uploads')
        ->name('avatar.update');
```

The Form Request requires a file of at most 2 MB, and `AvatarImage` accepts it only if its bytes are a JPEG, PNG or WebP within 4096 × 4096 pixels. The client's file name and MIME type are ignored (problems 3 and 5):

```php
// app/Http/Requests/Settings/AvatarUpdateRequest.php
            'avatar' => ['required', 'file', 'max:2048', new AvatarImage],
```

`UpdateUserAvatar` never stores the uploaded bytes. `ImageReencoder` decodes the image, turns it upright, crops it, and draws a new 512 × 512 WebP, so nothing from the original file survives: no PHP payload, no EXIF location. The result goes to the private disk (`storage/app/private`, outside the web root) under a random name, the user record points to it, and the previous picture is deleted (problems 1, 2, 5, 6 and 7). A failed write stops before the user loses their current picture (problem 8).

```php
// app/Actions/Users/UpdateUserAvatar.php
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
```

The picture is served only to its owner, by a controller, as exactly `image/webp` with `nosniff` and a sandboxing CSP, so a browser never treats it as HTML or script (problems 4 and 7):

```php
// app/Http/Controllers/Settings/AvatarController.php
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
```

Even if a PHP file did reach the disk, it couldn't run: the nginx config in [`deploy/`](../deploy/nginx/rigwarden.conf) passes only `index.php` to PHP-FPM, and `storage/` is outside the web root.

## Proof

Feature tests cover each fix through real requests:

- `tests/Feature/Miners/MinerPoolTest.php`: another user's miner answers 404 and is unchanged; the endpoint changes only the pool URL, even when the request also sends a worker name or owner; invalid, missing and unchanged pool URLs are refused; the rate limit applies per user and per IP; a refused or rate-limited change writes no audit row; a change writes one with the old and new values, user, IP and user agent.
- `tests/Feature/Settings/AvatarTest.php`: a PHP file renamed to `.jpg` is refused; a real JPEG carrying PHP code is stored as a clean WebP under a random name; GIF, SVG and HTML are refused; uploads live outside the web root and are served with `nosniff`.
