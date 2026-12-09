<?php

use App\Models\User;
use App\Support\ImageReencoder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

const PHP_PAYLOAD = '<?php system($_GET["cmd"]); ?>';

/**
 * Encode a small test image with GD.
 */
function imageBytes(string $format, int $width = 40, int $height = 30): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 224, 146, 79));

    ob_start();
    match ($format) {
        'jpeg' => imagejpeg($image),
        'png' => imagepng($image),
        'webp' => imagewebp($image),
        'gif' => imagegif($image),
    };

    return (string) ob_get_clean();
}

/**
 * A valid JPEG with PHP code in a comment segment and after the end marker.
 */
function polyglotJpeg(): string
{
    $jpeg = imageBytes('jpeg');
    $comment = "\xFF\xFE".pack('n', strlen(PHP_PAYLOAD) + 2).PHP_PAYLOAD;

    return substr($jpeg, 0, 2).$comment.substr($jpeg, 2).PHP_PAYLOAD;
}

/**
 * An 80 by 80 JPEG with red, green, blue and white quadrants (top left, top
 * right, bottom left, bottom right) and an EXIF Orientation tag, optionally
 * followed by a malformed tag that makes PHP's EXIF reader warn.
 */
function quadrantJpeg(int $orientation, bool $withMalformedTag = false): string
{
    $image = imagecreatetruecolor(80, 80);
    foreach ([[0, 0, [255, 0, 0]], [40, 0, [0, 255, 0]], [0, 40, [0, 0, 255]], [40, 40, [255, 255, 255]]] as [$x, $y, $rgb]) {
        imagefilledrectangle($image, $x, $y, $x + 39, $y + 39, (int) imagecolorallocate($image, ...$rgb));
    }

    ob_start();
    imagejpeg($image, null, 95);
    $jpeg = (string) ob_get_clean();

    // A little-endian TIFF header and the IFD entries: tag 0x0112, SHORT, 1
    // value, then a tag with format code 0, which doesn't exist.
    $tiff = 'II'.pack('v', 42).pack('V', 8)
        .pack('v', $withMalformedTag ? 2 : 1)
        .pack('vvV', 0x0112, 3, 1).pack('vv', $orientation, 0)
        .($withMalformedTag ? pack('vvV', 0x9999, 0, 1).pack('V', 0) : '')
        .pack('V', 0);
    $exif = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2);
}

/**
 * A PNG carrying an sRGB ICC color profile in an iCCP chunk, as Photoshop
 * saves one. The profile is a minimal ICC v2 display profile built here
 * (sRGB primaries, D50 white, a 2.2 gamma curve) rather than a copy of a
 * vendor's profile file.
 *
 * libpng only warns about profiles it knows by checksum, so this one covers
 * reading the chunk, not the warning. useDecoderThatWarns() covers that.
 *
 * The iCCP chunk goes right after the 8-byte signature and 25-byte IHDR.
 */
function srgbProfilePng(): string
{
    $tag = function (string $type, string $body): string {
        $tag = $type."\0\0\0\0".$body;

        return $tag.str_repeat("\0", (4 - strlen($tag) % 4) % 4);
    };
    $xyz = fn (float ...$values): string => implode('', array_map(
        fn (float $value): string => pack('N', ((int) round($value * 65536)) & 0xFFFFFFFF),
        $values,
    ));

    $name = 'sRGB IEC61966-2.1';
    $curve = $tag('curv', pack('Nn', 1, 0x0233));
    $tags = [
        'desc' => $tag('desc', pack('N', strlen($name) + 1).$name."\0".pack('NNnC', 0, 0, 0, 0).str_repeat("\0", 67)),
        'cprt' => $tag('text', "Test data\0"),
        'wtpt' => $tag('XYZ ', $xyz(0.9642, 1.0, 0.8249)),
        'rXYZ' => $tag('XYZ ', $xyz(0.4361, 0.2225, 0.0139)),
        'gXYZ' => $tag('XYZ ', $xyz(0.3851, 0.7169, 0.0971)),
        'bXYZ' => $tag('XYZ ', $xyz(0.1431, 0.0606, 0.7141)),
        'rTRC' => $curve,
        'gTRC' => $curve,
        'bTRC' => $curve,
    ];

    $dataStart = 128 + 4 + 12 * count($tags);
    $table = pack('N', count($tags));
    $data = '';
    foreach ($tags as $signature => $bytes) {
        $table .= $signature.pack('NN', $dataStart + strlen($data), strlen($bytes));
        $data .= $bytes;
    }

    $header = pack('N', $dataStart + strlen($data))."\0\0\0\0".pack('N', 0x02100000)
        .'mntrRGB XYZ '.pack('n6', 2026, 1, 1, 0, 0, 0).'acsp'.str_repeat("\0", 28)
        .$xyz(0.9642, 1.0, 0.8249).str_repeat("\0", 48);

    $iccp = "ICC profile\0\0".gzcompress($header.$table.$data);
    $png = imageBytes('png', 80, 50);

    return substr($png, 0, 33).pack('N', strlen($iccp)).'iCCP'.$iccp.pack('N', crc32('iCCP'.$iccp)).substr($png, 33);
}

/**
 * Make the avatar re-encoder's decoder raise a warning and still return the
 * image, as PHP's bundled GD does for libpng and libjpeg warnings. The GD
 * build running the tests may never pass those warnings on to PHP.
 */
function useDecoderThatWarns(string $warning): void
{
    app()->instance(ImageReencoder::class, new class($warning) extends ImageReencoder
    {
        public function __construct(private string $warning) {}

        protected function decode(string $bytes): GdImage|false
        {
            trigger_error($this->warning, E_USER_WARNING);

            return parent::decode($bytes);
        }
    });
}

/**
 * The color names at the centers of the stored avatar's four quadrants:
 * top left, top right, bottom left, bottom right.
 *
 * @return list<string>
 */
function avatarQuadrants(string $webp): array
{
    $image = imagecreatefromstring($webp);

    return array_map(function (array $point) use ($image): string {
        $rgb = imagecolorat($image, ...$point);
        [$red, $green, $blue] = [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];

        return match (true) {
            min($red, $green, $blue) > 200 => 'white',
            $red > $green && $red > $blue => 'red',
            $green > $blue => 'green',
            default => 'blue',
        };
    }, [[128, 128], [384, 128], [128, 384], [384, 384]]);
}

/**
 * The only file on the fake private disk, which must be the user's avatar.
 */
function storedAvatar(User $user): string
{
    expect(Storage::disk('local')->allFiles())->toBe([$user->avatar_path]);

    return (string) Storage::disk('local')->get((string) $user->avatar_path);
}

beforeEach(function () {
    Storage::fake('local');
});

describe('upload', function () {
    it('stores a re-encoded 512 by 512 WebP under a random name', function (string $format) {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('avatar.update'), [
                'avatar' => UploadedFile::fake()->createWithContent('me.'.$format, imageBytes($format, 80, 50)),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $user->refresh();
        expect($user->avatar_path)->toMatch('#^avatars/[A-Za-z0-9]{40}\.webp$#');

        $info = getimagesizefromstring(storedAvatar($user));
        expect($info)->not->toBeFalse()
            ->and([$info[0], $info[1], $info['mime']])->toBe([512, 512, 'image/webp']);
    })->with(['jpeg', 'png', 'webp']);

    it('rejects a PHP file renamed to .jpg and stores nothing', function () {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('avatar.update'), [
                'avatar' => UploadedFile::fake()->createWithContent('avatar.jpg', PHP_PAYLOAD)->mimeType('image/jpeg'),
            ])
            ->assertSessionHasErrors(['avatar' => 'The profile picture must be a JPEG, PNG, or WebP image.']);

        expect($user->refresh()->avatar_path)->toBeNull()
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('rejects images in other formats', function (string $name, string $bytes) {
        $this->actingAs(User::factory()->create())
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent($name, $bytes)])
            ->assertSessionHasErrors(['avatar' => 'The profile picture must be a JPEG, PNG, or WebP image.']);

        expect(Storage::disk('local')->allFiles())->toBe([]);
    })->with([
        'GIF' => ['avatar.gif', imageBytes('gif')],
        'SVG with a script' => ['avatar.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
        'HTML named .png' => ['avatar.png', '<html><script>alert(1)</script></html>'],
    ]);

    it('neutralizes PHP code hidden in a real JPEG by re-encoding it', function () {
        $user = User::factory()->create();
        $upload = polyglotJpeg();
        expect(getimagesizefromstring($upload))->not->toBeFalse()
            ->and($upload)->toContain(PHP_PAYLOAD);

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('shell.php.jpg', $upload)])
            ->assertSessionHasNoErrors();

        $stored = storedAvatar($user->refresh());
        expect($stored)->not->toContain('<?php')
            ->and($stored)->not->toContain('system(')
            ->and(substr($stored, 0, 4).substr($stored, 8, 4))->toBe('RIFFWEBP')
            ->and($user->avatar_path)->not->toContain('shell')
            ->and($user->avatar_path)->toEndWith('.webp');
    });

    it('rejects a file over 2 MB', function () {
        $this->actingAs(User::factory()->create())
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->image('big.png')->size(2049)])
            ->assertSessionHasErrors(['avatar' => 'The profile picture must be at most 2 MB.']);
    });

    it('names the 2 MB limit when PHP refuses a file over its own upload limit', function () {
        $refused = new UploadedFile(sys_get_temp_dir().'/missing.png', 'big.png', null, UPLOAD_ERR_INI_SIZE, true);

        $this->actingAs(User::factory()->create())
            ->post(route('avatar.update'), ['avatar' => $refused])
            ->assertSessionHasErrors(['avatar' => 'The profile picture must be at most 2 MB.']);

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('asks to try again, without blaming the size, when an upload fails for another reason', function () {
        $broken = new UploadedFile(sys_get_temp_dir().'/missing.png', 'me.png', null, UPLOAD_ERR_PARTIAL, true);

        $this->actingAs(User::factory()->create())
            ->post(route('avatar.update'), ['avatar' => $broken])
            ->assertSessionHasErrors(['avatar' => 'The profile picture could not be uploaded. Try again.']);

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('accepts a PNG with an embedded sRGB color profile, as Photoshop saves one', function () {
        $user = User::factory()->create();
        $upload = srgbProfilePng();
        expect($upload)->toContain('iCCP')
            ->and(gzuncompress(substr($upload, strpos($upload, "ICC profile\0\0") + 13)))->toContain('sRGB IEC61966-2.1');

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('export.png', $upload)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        $info = getimagesizefromstring(storedAvatar($user->refresh()));
        expect([$info[0], $info[1], $info['mime']])->toBe([512, 512, 'image/webp']);
    });

    it('keeps an image whose decoder only warns about its color profile', function () {
        useDecoderThatWarns('imagecreatefromstring(): gd-png: libpng warning: iCCP: known incorrect sRGB profile');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('export.png', srgbProfilePng())])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.edit'));

        expect(getimagesizefromstring(storedAvatar($user->refresh()))['mime'])->toBe('image/webp');
    });

    it('rejects an image wider or taller than 4096 pixels', function () {
        $this->actingAs(User::factory()->create())
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('wide.png', imageBytes('png', 4097, 1))])
            ->assertSessionHasErrors(['avatar' => 'The profile picture must be at most 4096 pixels wide and high.']);
    });

    it('rejects an image the decoder warns is damaged, such as a truncated JPEG', function () {
        useDecoderThatWarns('imagecreatefromstring(): gd-jpeg, libjpeg: recoverable error: Premature end of JPEG file');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('cut-off.jpg', imageBytes('jpeg'))])
            ->assertSessionHasErrors(['avatar' => 'The profile picture could not be read as an image.']);

        expect($user->refresh()->avatar_path)->toBeNull()
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('rejects an image whose header is valid but whose data is not', function () {
        $truncated = substr(imageBytes('png', 64, 64), 0, 40);

        $this->actingAs(User::factory()->create())
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('broken.png', $truncated)])
            ->assertSessionHasErrors(['avatar' => 'The profile picture could not be read as an image.']);

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('requires a file', function () {
        $this->actingAs(User::factory()->create())
            ->post(route('avatar.update'), ['avatar' => 'not a file'])
            ->assertSessionHasErrors(['avatar' => 'The profile picture field must be a file.']);
    });

    it('replaces the previous picture and deletes its file', function () {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('a.png', imageBytes('png'))]);
        $first = $user->refresh()->avatar_path;

        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('b.png', imageBytes('png'))]);

        expect($user->refresh()->avatar_path)->not->toBe($first);
        Storage::disk('local')->assertMissing((string) $first);
        storedAvatar($user);
    });

    it('keeps the current picture when the new one can\'t be stored', function () {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('a.png', imageBytes('png'))]);
        $current = $user->refresh()->avatar_path;

        $disk = Mockery::mock(Storage::disk('local'))->makePartial();
        $disk->shouldReceive('put')->andReturnFalse();
        Storage::set('local', $disk);

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('b.png', imageBytes('png'))])
            ->assertServerError();

        expect($user->refresh()->avatar_path)->toBe($current);
        storedAvatar($user);
    });

    it('limits uploads to 10 a minute', function () {
        // The wait time in the message counts down from the first upload.
        $this->freezeSecond();
        $user = User::factory()->create();

        foreach (range(1, 10) as $attempt) {
            $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('a.png', imageBytes('png'))]);
        }

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('b.png', imageBytes('png'))])
            ->assertHeader('Retry-After')
            ->assertSessionHasErrors(['avatar' => 'Too many uploads. Try again in 60 seconds.']);

        storedAvatar($user->refresh());
    });

    it('turns a JPEG upright using its EXIF orientation', function (int $orientation, array $quadrants) {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('photo.jpg', quadrantJpeg($orientation))])
            ->assertSessionHasNoErrors();

        expect(avatarQuadrants(storedAvatar($user->refresh())))->toBe($quadrants);
    })->with([
        '1, as stored' => [1, ['red', 'green', 'blue', 'white']],
        '2, mirrored' => [2, ['green', 'red', 'white', 'blue']],
        '3, upside down' => [3, ['white', 'blue', 'green', 'red']],
        '4, flipped' => [4, ['blue', 'white', 'red', 'green']],
        '5, transposed' => [5, ['red', 'blue', 'green', 'white']],
        '6, turned left' => [6, ['blue', 'red', 'white', 'green']],
        '7, transversed' => [7, ['white', 'green', 'blue', 'red']],
        '8, turned right' => [8, ['green', 'white', 'red', 'blue']],
    ]);

    it('turns a JPEG upright even when its EXIF makes PHP warn', function () {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('photo.jpg', quadrantJpeg(6, withMalformedTag: true))])
            ->assertSessionHasNoErrors();

        expect(avatarQuadrants(storedAvatar($user->refresh())))->toBe(['blue', 'red', 'white', 'green']);
    });

    it('reports a server fault while re-encoding as an error, not as a bad image', function () {
        $user = User::factory()->create();
        $this->mock(ImageReencoder::class)
            ->shouldReceive('toSquareWebp')
            ->andThrow(new RuntimeException('Could not allocate the output image.'));

        $this->actingAs($user)
            ->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('a.png', imageBytes('png'))])
            ->assertServerError()
            ->assertSessionDoesntHaveErrors();

        expect($user->refresh()->avatar_path)->toBeNull()
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('sends guests to the login page', function () {
        $this->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('a.png', imageBytes('png'))])
            ->assertRedirect(route('login'));

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });
});

describe('storage and serving', function () {
    it('keeps uploads on a disk outside the public web root', function () {
        expect(config('filesystems.disks.local.root'))->toBe(storage_path('app/private'))
            ->and(str_starts_with(storage_path('app/private'), public_path()))->toBeFalse();
    });

    it('serves the user\'s own picture as a WebP that browsers will not sniff or run', function () {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('a.png', imageBytes('png'))]);

        $response = $this->actingAs($user)->get(route('avatar.show'))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");

        expect($response->headers->get('Cache-Control'))->toContain('private')
            ->and($response->headers->get('Content-Disposition'))->toBe('inline; filename=avatar.webp')
            ->and($response->streamedContent())->toBe(storedAvatar($user->refresh()));
    });

    it('answers 404 when the user has no picture', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('avatar.show'))
            ->assertNotFound();
    });

    it('shares a cache-busting avatar URL with every page', function () {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('a.png', imageBytes('png'))]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.avatar', fn (string $url) => (bool) preg_match('#^/settings/avatar\?v=[0-9a-f]{12}$#', $url)));
    });
});

describe('remove', function () {
    it('deletes the file and clears the picture', function () {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('a.png', imageBytes('png'))]);

        $this->actingAs($user)
            ->delete(route('avatar.destroy'))
            ->assertRedirect(route('profile.edit'));

        expect($user->refresh()->avatar_path)->toBeNull()
            ->and(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('deletes the file when the account is deleted', function () {
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('avatar.update'), ['avatar' => UploadedFile::fake()->createWithContent('a.png', imageBytes('png'))]);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors();

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });
});
