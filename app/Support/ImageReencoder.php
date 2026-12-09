<?php

namespace App\Support;

use App\Exceptions\UnreadableImage;
use GdImage;
use RuntimeException;

/**
 * Turns untrusted image bytes into a fresh square WebP.
 *
 * Only JPEG, PNG and WebP are accepted, by their bytes rather than their file
 * name or claimed type. The output is drawn pixel by pixel into a new image,
 * so nothing from the original file (metadata, comments, appended data, a
 * PHP payload in a polyglot) survives.
 */
class ImageReencoder
{
    /**
     * The largest width or height accepted, which also bounds decoding memory.
     */
    public const int MAX_SIDE = 4096;

    /**
     * The width and height of every image this class produces.
     */
    public const int OUTPUT_SIDE = 512;

    /**
     * Decoder warnings that don't make an image unusable: libpng's warnings
     * about PNG color information (ICC profile, sRGB, chromaticity, gamma),
     * such as "iCCP: known incorrect sRGB profile" for the profile Photoshop
     * embeds. GD ignores those chunks, so they never change the pixels drawn.
     */
    private const string HARMLESS_DECODER_WARNING = '/libpng warning: (iCCP|sRGB|cHRM|gAMA):/';

    /**
     * Why the file can't be used, or null when its header looks acceptable.
     */
    public function problemWith(string $path): ?string
    {
        [$info] = $this->collectingWarnings(fn (): array|false => getimagesize($path));

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return 'The :attribute must be a JPEG, PNG, or WebP image.';
        }

        if ($info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            return 'The :attribute must be at most '.self::MAX_SIDE.' pixels wide and high.';
        }

        return null;
    }

    /**
     * Decode the image, turn it upright, crop it to a centered square, and
     * encode a new WebP.
     *
     * @throws UnreadableImage when the file isn't an image that can be decoded
     * @throws RuntimeException when the server can't produce the output
     */
    public function toSquareWebp(string $path): string
    {
        if ($this->problemWith($path) !== null) {
            throw new UnreadableImage('Not an accepted image.');
        }

        $bytes = (string) file_get_contents($path);
        [$source, $warnings] = $this->collectingWarnings(fn (): GdImage|false => $this->decode($bytes));

        if ($source === false) {
            throw new UnreadableImage('The image could not be decoded.');
        }

        // A decoder can warn and still return an image, such as libjpeg's
        // "Premature end of JPEG file" for a truncated upload, which would be
        // saved partly gray. Only color-information warnings are harmless.
        foreach ($warnings as $warning) {
            if (preg_match(self::HARMLESS_DECODER_WARNING, $warning) !== 1) {
                throw new UnreadableImage('The image decoder reported a problem: '.$warning);
            }
        }

        if (str_starts_with($bytes, "\xFF\xD8")) {
            $source = $this->upright($source, $this->exifOrientation($path));
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);

        $square = imagecreatetruecolor(self::OUTPUT_SIDE, self::OUTPUT_SIDE);

        if ($square === false) {
            throw new RuntimeException('Could not allocate the output image.');
        }

        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagefill($square, 0, 0, (int) imagecolorallocatealpha($square, 0, 0, 0, 127));
        imagecopyresampled(
            $square, $source,
            0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2),
            self::OUTPUT_SIDE, self::OUTPUT_SIDE, $side, $side,
        );

        ob_start();
        $encoded = imagewebp($square, null, 82);
        $webp = (string) ob_get_clean();

        if (! $encoded || $webp === '') {
            throw new RuntimeException('The image could not be encoded.');
        }

        return $webp;
    }

    /**
     * The JPEG's EXIF orientation (1 to 8), or 1 when it has none. Phone
     * cameras often store pixels sideways and set this tag instead of
     * rotating them, and re-encoding drops the tag, so it must be applied.
     */
    private function exifOrientation(string $path): int
    {
        if (! function_exists('exif_read_data')) {
            return 1;
        }

        // Phone EXIF often has odd maker tags that make PHP warn while it
        // still reads the rest.
        [$exif] = $this->collectingWarnings(fn (): array|false => exif_read_data($path, 'IFD0'));
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        return is_int($orientation) && $orientation >= 1 && $orientation <= 8 ? $orientation : 1;
    }

    /**
     * Rotate and mirror the image the way its EXIF orientation says to
     * display it. imagerotate() turns counterclockwise, so -90 is clockwise.
     */
    private function upright(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        if (in_array($orientation, [4, 5], true)) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        $degrees = match ($orientation) {
            3 => 180,
            5, 6, 7 => -90,
            8 => 90,
            default => 0,
        };

        if ($degrees === 0) {
            return $image;
        }

        return imagerotate($image, $degrees, 0) ?: throw new RuntimeException('Could not rotate the image.');
    }

    /**
     * Decode the image bytes with GD.
     *
     * Its own method so tests can make it warn the way PHP's bundled GD
     * does: the GD build running the tests may never warn at all.
     */
    protected function decode(string $bytes): GdImage|false
    {
        return imagecreatefromstring($bytes);
    }

    /**
     * Run an image call and return its result with the warnings and notices
     * it raised, instead of letting Laravel turn them into exceptions. The
     * caller decides which ones matter. Other error levels, such as
     * deprecations, still reach Laravel.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return array{0: T, 1: list<string>}
     */
    private function collectingWarnings(callable $call): array
    {
        $warnings = [];

        set_error_handler(function (int $level, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE);

        try {
            $result = $call();
        } finally {
            restore_error_handler();
        }

        return [$result, $warnings];
    }
}
