<?php

namespace App\Services;

use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Makes the small square picture shown in product lists, so a page of
 * products doesn't download dozens of full-size photos. Returns null when a
 * thumbnail can't be made safely; lists then show the original instead.
 */
class ProductThumbnail
{
    /**
     * Width and height in pixels: sharp at the 48px it's shown at, on any screen.
     */
    public const SIZE = 200;

    /**
     * A 2 MB file can unpack into a huge picture: decoding takes 4 bytes per
     * pixel, so 16 megapixels needs 64 MB of PHP's usual 128 MB.
     */
    private const MAX_PIXELS = 16_000_000;

    /**
     * @param  string  $imagePath  an image on the public disk
     * @return ?string the thumbnail's path on the same disk
     */
    public function make(string $imagePath): ?string
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($imagePath)) {
            return null;
        }

        $file = $disk->path($imagePath);
        $info = @getimagesize($file);

        if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }

        // Phones save photos sideways with a note saying how to turn them.
        // Without the extension that reads the note, we'd get it wrong.
        if ($info[2] === IMAGETYPE_JPEG && ! function_exists('exif_read_data')) {
            return null;
        }

        $image = @imagecreatefromstring((string) file_get_contents($file));

        if ($image === false) {
            return null;
        }

        $thumbnail = $this->turnUpright($this->cropToSquare($image), $info[2] === IMAGETYPE_JPEG ? $file : null);

        ob_start();
        imagewebp($thumbnail, null, 82);

        $path = 'products/thumbs/'.pathinfo($imagePath, PATHINFO_FILENAME).'.webp';

        return $disk->put($path, (string) ob_get_clean()) ? $path : null;
    }

    /**
     * The middle of the picture, scaled to the thumbnail size, keeping transparency.
     */
    private function cropToSquare(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $side = min($width, $height);

        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($square, false);
        imagesavealpha($square, true);
        imagecopyresampled(
            $square, $image,
            0, 0, intdiv($width - $side, 2), intdiv($height - $side, 2),
            self::SIZE, self::SIZE, $side, $side,
        );

        return $square;
    }

    /**
     * Rotate according to the photo's EXIF "Orientation". Done on the small
     * square, so it costs almost no memory.
     */
    private function turnUpright(GdImage $square, ?string $jpegFile): GdImage
    {
        $orientation = $jpegFile ? (@exif_read_data($jpegFile)['Orientation'] ?? 1) : 1;

        $degrees = match ((int) $orientation) {
            3 => 180,
            6 => 270,
            8 => 90,
            default => 0,
        };

        return $degrees ? (imagerotate($square, $degrees, 0) ?: $square) : $square;
    }
}
