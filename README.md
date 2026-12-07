# Laravel Watermark

Apply an image or text watermark to a JPEG, PNG or WebP with PHP's GD extension. The result is returned as image bytes so the caller can decide where to store it.

## Requirements

- PHP 8.3 or later and Laravel 12 or 13.
- PHP GD with support for the formats you intend to use.
- GD with FreeType for text watermarks, plus a local TrueType font that covers the characters you intend to render.

## Installation

When the package is listed on Packagist:

```bash
composer require ptuzov/laravel-watermark:^0.1
```

For a tagged GitHub release before the Packagist listing, add the repository URL to your app first:

```bash
composer config repositories.laravel-watermark vcs https://github.com/YOUR-OWNER/laravel-watermark
composer require ptuzov/laravel-watermark:^0.1
```

Laravel discovers the service provider through Composer. If your application disables discovery for this package, register `Ptuzov\Watermark\WatermarkServiceProvider::class` in `bootstrap/providers.php`.

## Add a logo

Inject `Ptuzov\Watermark\Watermarker` or resolve it from Laravel's container. This example reads the source and a transparent PNG logo from a disk and stores the result under a different key.

```php
use Illuminate\Support\Facades\Storage;
use Ptuzov\Watermark\ImageFormat;
use Ptuzov\Watermark\Position;
use Ptuzov\Watermark\Watermarker;
use Ptuzov\Watermark\WatermarkOptions;

$disk = Storage::disk('local');
$watermarker = app(Watermarker::class);

$result = $watermarker->apply(
    source: $disk->get('originals/photo.jpg'),
    watermark: $disk->get('branding/logo.png'),
    options: new WatermarkOptions(
        position: Position::BottomRight,
        margin: 20,
        opacity: 70,
        maxWidthPercent: 18,
        quality: 90,
    ),
    format: ImageFormat::Webp,
);

$disk->put('exports/photo.webp', $result);
```

Configure the disk to throw on write failure or check the result of `put()` before recording the new path. For large batches, read and process one source at a time in a queue worker.

For a fixed display width, set `options: new WatermarkOptions(width: 180)`. This requests a 180-pixel stamp, preserves its aspect ratio, and allows it to grow when the source has room. Leave `width` unset to use percentage-based sizing.

## Add text

```php
use Ptuzov\Watermark\Watermarker;

$result = app(Watermarker::class)->text(
    source: $sourceBytes,
    text: '© Example',
    fontPath: resource_path('fonts/Brand-Regular.ttf'),
    fontSize: 36,
    color: '#ffffff',
);
```

Pass UTF-8 text up to 1,024 bytes. Supply a trusted local font from your application. GD and FreeType determine glyph coverage and text shaping. The font size is in points before scaling.

## Configure defaults

```bash
php artisan vendor:publish --tag=watermark-config
```

| `config/watermark.php` | Default | Meaning |
| --- | --- | --- |
| `position` | `bottom-right` | One of `top-left`, `top-center`, `top-right`, `center-left`, `center`, `center-right`, `bottom-left`, `bottom-center`, `bottom-right` |
| `margin` | `16` | Nonnegative edge inset in pixels, reduced as needed for tiny images |
| `opacity` | `100` | Percentage from 0 to 100, multiplied by each watermark pixel's opacity |
| `max_width_percent` | `25` | Maximum watermark width as a percentage of the source width, from 1 to 100 |
| `width` | `null` | Optional target width in pixels. Takes precedence over the percentage and can enlarge the watermark |
| `quality` | `85` | JPEG and WebP encoding quality from 0 to 100. PNG uses GD's lossless encoding |
| `max_pixels` | `12000000` | Pixel limit per input image and rendered text canvas |
| `max_bytes` | `16777216` | Encoded byte limit per input image |

Omit `options` to use the published defaults. When you pass a `WatermarkOptions` object, its values supply the complete set of render options. In plain PHP, construct the service with `new Watermarker()` and pass custom defaults and input limits to its constructor as needed.

## Output and errors

- The output keeps the source pixel dimensions and, by default, the source format. Supply an `ImageFormat` to convert. Use `ImageFormat::mimeType()` for an HTTP response or storage metadata.
- Watermarks fit the available area and keep their aspect ratio. Percentage-based sizing scales the watermark down as needed. PNG and WebP retain transparency. JPEG uses a white background when flattening transparency.
- The package works with still raster images. Re-encoding discards metadata such as EXIF orientation and ICC profiles. Normalize camera orientation before calling the package if needed. JPEG and WebP are re-encoded even at zero opacity.
- `WatermarkException` reports invalid or unsupported image data, limit violations, missing format support or a failed GD operation. `InvalidArgumentException` reports invalid options or text parameters. For uploads, also validate size at the request or storage boundary so oversized objects are rejected before being loaded into PHP memory.

## Render on demand

An HTTP controller can call `apply()` or `text()` when an image is first requested and return the resulting bytes with the selected format's `Content-Type`. Resolve the original from a known asset ID before reading storage. Cache the rendered bytes by asset and rendering options, and invalidate them when the source or watermark changes. Use a Laravel cache lock around generation if requests can arrive at the same time.

## Development

```bash
composer install
composer test
composer lint
```

The test suite exercises positioning, scaling, transparency, formats, limits, text and Laravel service registration. The text drawing test uses DejaVu Sans on Linux. For another system, set `WATERMARK_TEST_FONT` to an absolute path to a TrueType font with Cyrillic support.

See [CONTRIBUTING.md](CONTRIBUTING.md), [CHANGELOG.md](CHANGELOG.md) and [LICENSE](LICENSE).
