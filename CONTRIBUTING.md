# Contributing

Use PHP 8.3 or newer with GD, including WebP and FreeType support, and a local TrueType font with Cyrillic support. Run `composer install`, `composer test` and `composer lint` before opening a pull request.

Include a test that demonstrates each behavior change. Use small generated raster fixtures and assert pixel values or image properties. Encoded byte sequences can differ between GD versions.

## Releasing

1. Update the changelog and check that all PHP and Laravel combinations pass in GitHub Actions.
2. Push a SemVer tag for the approved release, starting with `v0.1.0`, and create the corresponding GitHub release.
3. Submit the repository URL to Packagist for the initial release. Verify that a clean Laravel app can install the tag.
