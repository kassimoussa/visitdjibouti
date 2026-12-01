<?php

namespace Tests\Support;

/**
 * Fabrique de vraies images (GD) en mémoire pour tester la génération de variantes.
 */
trait MakesImages
{
    protected function jpegBytes(int $width, int $height): string
    {
        $image = $this->noisyImage($width, $height);
        ob_start();
        imagejpeg($image, null, 90);

        return (string) ob_get_clean();
    }

    protected function pngBytes(int $width, int $height, bool $transparent = false): string
    {
        $image = $this->noisyImage($width, $height);

        if ($transparent) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            // Moitié gauche entièrement transparente
            $clear = imagecolorallocatealpha($image, 0, 0, 0, 127);
            imagefilledrectangle($image, 0, 0, intdiv($width, 2), $height, $clear);
        }

        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    protected function gifBytes(int $width, int $height): string
    {
        $image = $this->noisyImage($width, $height);
        ob_start();
        imagegif($image);

        return (string) ob_get_clean();
    }

    /**
     * @return array{0: int, 1: int, 2: string} largeur, hauteur, type MIME décodés depuis les octets
     */
    protected function describe(string $bytes): array
    {
        $info = getimagesizefromstring($bytes);

        return [$info[0], $info[1], $info['mime']];
    }

    private function noisyImage(int $width, int $height): \GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        mt_srand(42);
        for ($i = 0; $i < 60; $i++) {
            $color = imagecolorallocate($image, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
            imagefilledellipse($image, mt_rand(0, $width), mt_rand(0, $height), mt_rand(5, max(6, intdiv($width, 3))), mt_rand(5, max(6, intdiv($height, 3))), $color);
        }

        return $image;
    }
}
