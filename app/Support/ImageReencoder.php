<?php

namespace App\Support;

use ErrorException;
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
     * Why the file can't be used, or null when its header looks acceptable.
     */
    public function problemWith(string $path): ?string
    {
        $info = $this->quietly(fn (): array|false => getimagesize($path));

        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return 'The :attribute must be a JPEG, PNG, or WebP image.';
        }

        if ($info[0] < 1 || $info[1] < 1 || $info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            return 'The :attribute must be at most '.self::MAX_SIDE.' pixels wide and high.';
        }

        return null;
    }

    /**
     * Decode the image, crop it to a centered square, and encode a new WebP.
     *
     * @throws RuntimeException when the file isn't an image that can be decoded
     */
    public function toSquareWebp(string $path): string
    {
        if ($this->problemWith($path) !== null) {
            throw new RuntimeException('Not an accepted image.');
        }

        $bytes = (string) file_get_contents($path);
        $source = $this->quietly(fn (): GdImage|false => imagecreatefromstring($bytes));

        if ($source === false) {
            throw new RuntimeException('The image could not be decoded.');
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
     * Run a GD call whose warnings Laravel would otherwise turn into
     * exceptions, and treat any warning as a failure.
     *
     * @template T
     *
     * @param  callable(): (T|false)  $call
     * @return T|false
     */
    private function quietly(callable $call): mixed
    {
        try {
            return $call();
        } catch (ErrorException) {
            return false;
        }
    }
}
