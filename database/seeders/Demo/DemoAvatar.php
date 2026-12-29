<?php

namespace Database\Seeders\Demo;

/** A synthetic picture: initials on a colour. No face, no downloaded or copied image. */
final class DemoAvatar
{
    private const COLOURS = [[11, 61, 46], [31, 78, 121], [123, 63, 0], [90, 45, 110]];

    public static function png(string $initials, int $variant, int $size = 200): string
    {
        [$r, $g, $b] = self::COLOURS[$variant % count(self::COLOURS)];

        // The built-in GD font is tiny: draw small, then scale up. No font file needed.
        $small = imagecreatetruecolor(40, 40);
        imagefill($small, 0, 0, (int) imagecolorallocate($small, $r, $g, $b));
        $text = substr($initials, 0, 3);
        imagestring($small, 5, (int) ((40 - strlen($text) * imagefontwidth(5)) / 2), 12, $text, (int) imagecolorallocate($small, 255, 255, 255));

        ob_start();
        imagepng(imagescale($small, $size, $size, IMG_NEAREST_NEIGHBOUR));

        return (string) ob_get_clean();
    }
}
