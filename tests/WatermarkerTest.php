<?php

declare(strict_types=1);

namespace Ptuzov\Watermark\Tests;

use GdImage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ptuzov\Watermark\ImageFormat;
use Ptuzov\Watermark\Position;
use Ptuzov\Watermark\Watermarker;
use Ptuzov\Watermark\WatermarkException;
use Ptuzov\Watermark\WatermarkOptions;

final class WatermarkerTest extends TestCase
{
    #[DataProvider('positions')]
    public function test_it_places_the_stamp_at_each_anchor(Position $position, int $x, int $y): void
    {
        $options = new WatermarkOptions(position: $position, margin: 3);
        $bytes = (new Watermarker)->apply($this->png(40, 30, 0), $this->png(8, 6, 0xFFFFFF), $options);
        $image = imagecreatefromstring($bytes);

        self::assertSame([40, 30], [imagesx($image), imagesy($image)]);
        self::assertSame(0xFFFFFF, imagecolorat($image, $x, $y));
        self::assertSame(0xFFFFFF, imagecolorat($image, $x + 7, $y + 5));
        self::assertSame(0, imagecolorat($image, $x - 1, $y));
        self::assertSame(0, imagecolorat($image, $x, $y - 1));
    }

    public static function positions(): iterable
    {
        yield 'top left' => [Position::TopLeft, 3, 3];
        yield 'top center' => [Position::TopCenter, 16, 3];
        yield 'top right' => [Position::TopRight, 29, 3];
        yield 'center left' => [Position::CenterLeft, 3, 12];
        yield 'center' => [Position::Center, 16, 12];
        yield 'center right' => [Position::CenterRight, 29, 12];
        yield 'bottom left' => [Position::BottomLeft, 3, 21];
        yield 'bottom center' => [Position::BottomCenter, 16, 21];
        yield 'bottom right' => [Position::BottomRight, 29, 21];
    }

    public function test_it_fits_a_tall_stamp_within_the_margin(): void
    {
        $options = new WatermarkOptions(position: Position::BottomRight, margin: 2, maxWidthPercent: 50);
        $result = (new Watermarker)->apply($this->png(50, 24, 0), $this->png(30, 60, 0xFFFFFF), $options);
        $image = imagecreatefromstring($result);

        self::assertSame(0xFFFFFF, imagecolorat($image, 38, 2));
        self::assertSame(0xFFFFFF, imagecolorat($image, 47, 21));
        self::assertSame(0, imagecolorat($image, 37, 2));
        self::assertSame(0, imagecolorat($image, 48, 21));
    }

    public function test_fixed_width_can_enlarge_the_stamp_and_takes_priority_over_the_percentage(): void
    {
        $options = new WatermarkOptions(position: Position::TopLeft, margin: 3, maxWidthPercent: 10, width: 14);
        $output = (new Watermarker)->apply($this->png(40, 30, 0), $this->png(7, 4, 0xFFFFFF), $options);
        $image = imagecreatefromstring($output);

        self::assertSame(0xFFFFFF, imagecolorat($image, 16, 10));
        self::assertSame(0, imagecolorat($image, 17, 10));
        self::assertSame(0, imagecolorat($image, 16, 11));
    }

    public function test_fixed_width_fits_the_image_without_distorting_a_tall_stamp(): void
    {
        $options = new WatermarkOptions(position: Position::TopLeft, margin: 2, width: 100);
        $output = (new Watermarker)->apply($this->png(40, 24, 0), $this->png(5, 10, 0xFFFFFF), $options);
        $image = imagecreatefromstring($output);

        self::assertSame(0xFFFFFF, imagecolorat($image, 11, 21));
        self::assertSame(0, imagecolorat($image, 12, 21));
        self::assertSame(0, imagecolorat($image, 11, 22));
    }

    public function test_percentage_width_does_not_enlarge_a_small_stamp(): void
    {
        $options = new WatermarkOptions(position: Position::TopLeft, margin: 0, maxWidthPercent: 100);
        $output = (new Watermarker)->apply($this->png(40, 24, 0), $this->png(5, 10, 0xFFFFFF), $options);
        $image = imagecreatefromstring($output);

        self::assertSame(0xFFFFFF, imagecolorat($image, 4, 9));
        self::assertSame(0, imagecolorat($image, 5, 9));
        self::assertSame(0, imagecolorat($image, 4, 10));
    }

    public function test_it_resamples_transparency_and_preserves_a_palette_background(): void
    {
        $source = imagecreate(32, 24);
        imagecolortransparent($source, imagecolorallocate($source, 0, 0, 0));
        $options = new WatermarkOptions(position: Position::TopLeft, margin: 2, opacity: 50);
        $bytes = (new Watermarker)->apply($this->encodePng($source), $this->png(16, 16, 0x3F00FF00), $options);
        $image = imagecreatefromstring($bytes);

        $marked = imagecolorsforindex($image, imagecolorat($image, 2, 2));
        self::assertSame(['red' => 0, 'green' => 255, 'blue' => 0, 'alpha' => 95], $marked);
        self::assertSame(127, imagecolorat($image, 10, 2) >> 24);
        self::assertSame(127, imagecolorat($image, 0, 0) >> 24);
    }

    public function test_transparent_stamp_pixels_leave_the_opaque_source_visible(): void
    {
        $overlay = $this->canvas(4, 4, 0x7F000000);
        imagesetpixel($overlay, 0, 0, 0xFFFFFF);
        $options = new WatermarkOptions(position: Position::TopLeft, margin: 0);

        $output = (new Watermarker)->apply($this->png(20, 20, 0x336699), $this->encodePng($overlay), $options);
        $image = imagecreatefromstring($output);
        self::assertSame(0xFFFFFF, imagecolorat($image, 0, 0));
        self::assertSame(0x336699, imagecolorat($image, 1, 0));
    }

    public function test_it_can_make_the_stamp_invisible_on_a_tiny_image(): void
    {
        $original = $this->png(1, 1, 0x4090AA);
        $stamp = $this->png(8, 8, 0xFFFFFF);

        $unmarked = (new Watermarker)->apply($original, $stamp, new WatermarkOptions(opacity: 0));
        $marked = (new Watermarker)->apply($original, $stamp);

        self::assertSame(0x4090AA, imagecolorat(imagecreatefromstring($unmarked), 0, 0));
        self::assertSame(0xFFFFFF, imagecolorat(imagecreatefromstring($marked), 0, 0));
    }

    #[DataProvider('outputFormats')]
    public function test_it_converts_and_defaults_to_the_source_format(ImageFormat $format, int $imageType): void
    {
        $source = $this->png(80, 60, 0x7F000000);
        $stamp = $this->png(6, 6, 0xFF0000);
        $watermarker = new Watermarker;
        $encoded = $watermarker->apply($source, $stamp, format: $format);
        $encodedAgain = $watermarker->apply($encoded, $stamp);

        self::assertSame($imageType, getimagesizefromstring($encodedAgain)[2]);
        self::assertSame($format->mimeType(), getimagesizefromstring($encoded)['mime']);

        $image = imagecreatefromstring($encoded);
        self::assertSame([80, 60], [imagesx($image), imagesy($image)]);
        if ($format === ImageFormat::Jpeg) {
            self::assertSame(0xFFFFFF, imagecolorat($image, 0, 0));
        } else {
            self::assertSame(127, imagecolorat($image, 0, 0) >> 24);
        }
    }

    public static function outputFormats(): iterable
    {
        yield 'jpeg' => [ImageFormat::Jpeg, IMAGETYPE_JPEG];
        yield 'png' => [ImageFormat::Png, IMAGETYPE_PNG];
        yield 'webp' => [ImageFormat::Webp, IMAGETYPE_WEBP];
    }

    public function test_it_draws_text_in_the_requested_color(): void
    {
        $font = getenv('WATERMARK_TEST_FONT') ?: '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';
        if (! is_file($font)) {
            self::markTestSkipped('Set WATERMARK_TEST_FONT to a local TrueType font.');
        }

        $source = $this->png(320, 100, 0);
        $options = new WatermarkOptions(position: Position::TopLeft, margin: 4, maxWidthPercent: 100);
        $bytes = (new Watermarker)->text($source, 'Текст', $font, fontSize: 24, color: '#58da63', options: $options);
        $image = imagecreatefromstring($bytes);

        for ($y = 4; $y < 45; $y++) {
            for ($x = 4; $x < 140; $x++) {
                if (imagecolorat($image, $x, $y) === 0x58DA63) {
                    self::assertSame(0, imagecolorat($image, 0, 0));

                    return;
                }
            }
        }

        self::fail('Text did not render in the requested color.');
    }

    public function test_it_rejects_an_unreadable_font(): void
    {
        $this->expectException(WatermarkException::class);
        $this->expectExceptionMessage('font file is unreadable');

        (new Watermarker)->text($this->png(120, 80, 0), 'Text', __DIR__.'/missing.ttf');
    }

    public function test_it_rejects_non_image_bytes(): void
    {
        $this->expectException(WatermarkException::class);
        $this->expectExceptionMessage('Expected a JPEG, PNG or WebP');

        (new Watermarker)->apply('<svg/>', $this->png(2, 2, 0));
    }

    public function test_it_rejects_a_truncated_image_with_a_readable_header(): void
    {
        $damaged = substr($this->png(10, 10, 0xFFFFFF), 0, 33);
        self::assertSame(10, getimagesizefromstring($damaged)[0]);
        $this->expectException(WatermarkException::class);
        $this->expectExceptionMessage('could not decode');

        (new Watermarker)->apply($damaged, $this->png(2, 2, 0));
    }

    public function test_it_checks_input_byte_limit(): void
    {
        $this->expectException(WatermarkException::class);
        $this->expectExceptionMessage('byte limit');

        (new Watermarker(maxBytes: 32))->apply($this->png(8, 8, 0), $this->png(2, 2, 0));
    }

    public function test_it_checks_overlay_pixel_limit(): void
    {
        $this->expectException(WatermarkException::class);
        $this->expectExceptionMessage('pixel limit');

        (new Watermarker(maxPixels: 100))->apply($this->png(8, 8, 0), $this->png(11, 10, 0));
    }

    #[DataProvider('invalidOptions')]
    public function test_it_rejects_values_outside_the_option_ranges(array $options): void
    {
        $this->expectException(InvalidArgumentException::class);

        new WatermarkOptions(...$options);
    }

    public static function invalidOptions(): iterable
    {
        yield 'negative margin' => [['margin' => -1]];
        yield 'excess opacity' => [['opacity' => 101]];
        yield 'no width' => [['maxWidthPercent' => 0]];
        yield 'excess quality' => [['quality' => 101]];
        yield 'zero fixed width' => [['width' => 0]];
    }

    private function canvas(int $width, int $height, int $color): GdImage
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagefill($image, 0, 0, $color);

        return $image;
    }

    private function png(int $width, int $height, int $color): string
    {
        return $this->encodePng($this->canvas($width, $height, $color));
    }

    private function encodePng(GdImage $image): string
    {
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return ob_get_clean();
    }
}
