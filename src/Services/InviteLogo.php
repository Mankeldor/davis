<?php

namespace App\Services;

/**
 * The logo of the scheduling emails, when it is uploaded in the dashboard.
 *
 * It lives in var/, which an update leaves alone, and is always a PNG drawn anew from the
 * upload: mail clients show little else reliably, and nothing but pixels gets through.
 */
class InviteLogo
{
    /** The space the emails have for it, in CSS pixels */
    public const WIDTH = 200;
    public const HEIGHT = 48;

    public const MAX_BYTES = 2 * 1024 * 1024;

    /** Kept larger than it is shown, for high-resolution screens */
    private const SCALE = 3;

    /** An image is unpacked into memory, so its dimensions count and not the size of the file */
    private const MAX_PIXELS = 8_000_000;

    public function __construct(private string $directory)
    {
    }

    public function path(): ?string
    {
        $path = $this->file();

        return is_file($path) && is_readable($path) ? $path : null;
    }

    /**
     * Changes with the image, so that its address can be cached for good.
     */
    public function version(): ?string
    {
        $path = $this->path();

        return $path ? substr((string) hash_file('sha256', $path), 0, 12) : null;
    }

    /**
     * The size to show it in. Outlook ignores `max-width`, so the emails need numbers.
     *
     * @return array{int, int}|null width and height
     */
    public function displaySize(): ?array
    {
        $path = $this->path();
        $size = $path ? @getimagesize($path) : false;

        return $size ? self::fit($size[0], $size[1], self::WIDTH, self::HEIGHT) : null;
    }

    /**
     * @throws \InvalidArgumentException when it is not an image that can be used
     * @throws \RuntimeException         when it cannot be written
     */
    public function store(string $contents): void
    {
        $size = @getimagesizefromstring($contents);
        if (!$size || !\in_array($size[2], [\IMAGETYPE_PNG, \IMAGETYPE_JPEG, \IMAGETYPE_GIF, \IMAGETYPE_WEBP], true)
            || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) {
            throw new \InvalidArgumentException('Not an image that can be used.');
        }

        $source = @imagecreatefromstring($contents);
        if (!$source) {
            throw new \InvalidArgumentException('The image cannot be read.');
        }

        [$width, $height] = self::fit($size[0], $size[1], self::WIDTH * self::SCALE, self::HEIGHT * self::SCALE);
        $image = imagecreatetruecolor($width, $height);
        if (false === $image) {
            throw new \RuntimeException('The logo cannot be drawn.');
        }
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagecopyresampled($image, $source, 0, 0, 0, 0, $width, $height, $size[0], $size[1]);

        if (!is_dir($this->directory) && !@mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new \RuntimeException(sprintf('The directory "%s" cannot be created.', $this->directory));
        }

        // Renamed into place, so that no email gets half a file
        $temporary = $this->file().'.'.bin2hex(random_bytes(4));
        if (!@imagepng($image, $temporary) || !@rename($temporary, $this->file())) {
            @unlink($temporary);
            throw new \RuntimeException(sprintf('The logo cannot be written to "%s".', $this->directory));
        }
    }

    public function remove(): void
    {
        if (is_file($this->file()) && !@unlink($this->file())) {
            throw new \RuntimeException(sprintf('The logo in "%s" cannot be deleted.', $this->directory));
        }
    }

    private function file(): string
    {
        return $this->directory.'/invite-logo.png';
    }

    /**
     * @return array{int, int}
     */
    private static function fit(int $width, int $height, int $maxWidth, int $maxHeight): array
    {
        $ratio = min(1.0, (float) $maxWidth / (float) $width, (float) $maxHeight / (float) $height);

        return [max(1, (int) round((float) $width * $ratio)), max(1, (int) round((float) $height * $ratio))];
    }
}
