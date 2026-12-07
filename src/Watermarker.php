<?php

declare(strict_types=1);

namespace Ptuzov\Watermark;

use GdImage;
use InvalidArgumentException;

final class Watermarker
{
    public function __construct(
        private readonly WatermarkOptions $defaults = new WatermarkOptions,
        private readonly int $maxPixels = 12_000_000,
        private readonly int $maxBytes = 16 * 1024 * 1024,
    ) {
        if ($maxPixels < 1 || $maxBytes < 1) {
            throw new InvalidArgumentException('Image limits must be positive.');
        }
    }

    public function apply(
        string $source,
        string $watermark,
        ?WatermarkOptions $options = null,
        ?ImageFormat $format = null,
    ): string {
        [$image, $sourceFormat] = $this->decode($source);
        [$overlay] = $this->decode($watermark);

        return $this->render($image, $overlay, $options ?? $this->defaults, $format ?? $sourceFormat);
    }

    public function text(
        string $source,
        string $text,
        string $fontPath,
        int $fontSize = 48,
        string $color = '#ffffff',
        ?WatermarkOptions $options = null,
        ?ImageFormat $format = null,
    ): string {
        [$image, $sourceFormat] = $this->decode($source);
        $overlay = $this->renderText($text, $fontPath, $fontSize, $color);

        return $this->render($image, $overlay, $options ?? $this->defaults, $format ?? $sourceFormat);
    }

    /** @return array{GdImage, ImageFormat} */
    private function decode(string $bytes): array
    {
        if (strlen($bytes) > $this->maxBytes) {
            throw new WatermarkException('Image exceeds the input byte limit.');
        }

        $size = @getimagesizefromstring($bytes);
        $format = match ($size[2] ?? null) {
            IMAGETYPE_JPEG => ImageFormat::Jpeg,
            IMAGETYPE_PNG => ImageFormat::Png,
            IMAGETYPE_WEBP => ImageFormat::Webp,
            default => throw new WatermarkException('Expected a JPEG, PNG or WebP image.'),
        };

        $this->checkDimensions($size[0], $size[1]);
        $this->checkFormat($format);
        $image = @imagecreatefromstring($bytes);

        if ($image === false || ! imagepalettetotruecolor($image)) {
            throw new WatermarkException('GD could not decode the image.');
        }

        return [$image, $format];
    }

    private function render(GdImage $image, GdImage $overlay, WatermarkOptions $options, ImageFormat $format): string
    {
        $this->checkFormat($format);
        $width = imagesx($image);
        $height = imagesy($image);
        $margin = min($options->margin, intdiv($width - 1, 2), intdiv($height - 1, 2));
        $overlayWidth = imagesx($overlay);
        $overlayHeight = imagesy($overlay);
        $requestedWidth = $options->width
            ?? min($overlayWidth, max(1, (int) floor($width * ($options->maxWidthPercent / 100))));
        $maxWidth = min($width - 2 * $margin, $requestedWidth);
        $maxHeight = $height - 2 * $margin;

        if ($maxWidth * $overlayHeight <= $maxHeight * $overlayWidth) {
            $targetWidth = $maxWidth;
            $targetHeight = max(1, intdiv($maxWidth * $overlayHeight, $overlayWidth));
        } else {
            $targetWidth = max(1, intdiv($maxHeight * $overlayWidth, $overlayHeight));
            $targetHeight = $maxHeight;
        }

        if ($options->opacity > 0) {
            if ($targetWidth !== $overlayWidth || $targetHeight !== $overlayHeight) {
                $scaled = $this->transparentCanvas($targetWidth, $targetHeight);
                imagecopyresampled($scaled, $overlay, 0, 0, 0, 0, $targetWidth, $targetHeight, $overlayWidth, $overlayHeight);
                $overlay = $scaled;
            }

            if ($options->opacity < 100) {
                $this->applyOpacity($overlay, $options->opacity);
            }

            [$x, $y] = $options->position->coordinates($width - $targetWidth, $height - $targetHeight, $margin);
            imagealphablending($image, true);
            imagecopy($image, $overlay, $x, $y, 0, 0, $targetWidth, $targetHeight);
        }

        if ($format === ImageFormat::Jpeg) {
            $opaque = imagecreatetruecolor($width, $height);
            imagefill($opaque, 0, 0, 0xFFFFFF);
            imagecopy($opaque, $image, 0, 0, 0, 0, $width, $height);
            $image = $opaque;
        }

        return $this->encode($image, $format, $options->quality);
    }

    private function applyOpacity(GdImage $overlay, int $opacity): void
    {
        imagealphablending($overlay, false);

        $width = imagesx($overlay);
        $height = imagesy($overlay);
        $alpha = [];
        for ($value = 0; $value < 128; $value++) {
            $alpha[$value] = (127 - (int) round((127 - $value) * $opacity / 100)) << 24;
        }

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $pixel = imagecolorat($overlay, $x, $y);
                imagesetpixel($overlay, $x, $y, ($pixel & 0x00FFFFFF) | $alpha[$pixel >> 24]);
            }
        }
    }

    private function renderText(string $text, string $fontPath, int $fontSize, string $color): GdImage
    {
        if (! function_exists('imagettfbbox') || ! (gd_info()['FreeType Support'] ?? false)) {
            throw new WatermarkException('Text watermarks require GD with FreeType support.');
        }

        if (strlen($text) > 1024 || preg_match('/[^\p{Z}\s]/u', $text) !== 1 || str_contains($text, "\0")) {
            throw new InvalidArgumentException('Text must contain visible UTF-8 characters and fit within 1024 bytes.');
        }

        if ($fontSize < 1 || $fontSize > 256 || ! preg_match('/\A#[0-9a-f]{6}\z/i', $color)) {
            throw new InvalidArgumentException('Use a font size from 1 to 256 points and a color in #RRGGBB format.');
        }

        $font = str_contains($fontPath, "\0") ? false : realpath($fontPath);
        if ($font === false || ! is_file($font) || ! is_readable($font)) {
            throw new WatermarkException('The local font file is unreadable.');
        }

        $box = @imagettfbbox($fontSize, 0, $font, $text);
        if ($box === false) {
            throw new WatermarkException('GD could not measure the watermark text.');
        }

        $left = min($box[0], $box[2], $box[4], $box[6]);
        $top = min($box[1], $box[3], $box[5], $box[7]);
        $width = max($box[0], $box[2], $box[4], $box[6]) - $left + 1;
        $height = max($box[1], $box[3], $box[5], $box[7]) - $top + 1;
        $this->checkDimensions($width, $height);
        $overlay = $this->transparentCanvas($width, $height);

        if (@imagettftext($overlay, $fontSize, 0, -$left, -$top, (int) hexdec(substr($color, 1)), $font, $text) === false) {
            throw new WatermarkException('GD could not render the watermark text.');
        }

        return $overlay;
    }

    private function transparentCanvas(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagefill($image, 0, 0, 0x7F000000);

        return $image;
    }

    private function checkDimensions(int $width, int $height): void
    {
        if ($width < 1 || $height < 1 || $width > intdiv($this->maxPixels, $height)) {
            throw new WatermarkException('Image dimensions exceed the pixel limit or are invalid.');
        }
    }

    private function checkFormat(ImageFormat $format): void
    {
        $support = match ($format) {
            ImageFormat::Jpeg => IMG_JPG,
            ImageFormat::Png => IMG_PNG,
            ImageFormat::Webp => IMG_WEBP,
        };

        if ((imagetypes() & $support) === 0) {
            throw new WatermarkException("GD does not support {$format->value}.");
        }
    }

    private function encode(GdImage $image, ImageFormat $format, int $quality): string
    {
        imagesavealpha($image, true);
        ob_start();

        try {
            $success = match ($format) {
                ImageFormat::Jpeg => @imagejpeg($image, quality: $quality),
                ImageFormat::Png => @imagepng($image),
                ImageFormat::Webp => @imagewebp($image, quality: $quality),
            };
            $bytes = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        if (! $success || $bytes === false || (@getimagesizefromstring($bytes)['mime'] ?? null) !== $format->mimeType()) {
            throw new WatermarkException("GD could not encode {$format->value}.");
        }

        return $bytes;
    }
}
