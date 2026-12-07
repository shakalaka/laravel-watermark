<?php

declare(strict_types=1);

namespace Ptuzov\Watermark;

use InvalidArgumentException;

final readonly class WatermarkOptions
{
    public function __construct(
        public Position $position = Position::BottomRight,
        public int $margin = 16,
        public int $opacity = 100,
        public int $maxWidthPercent = 25,
        public int $quality = 85,
        public ?int $width = null,
    ) {
        if ($margin < 0) {
            throw new InvalidArgumentException('Margin must be zero or greater.');
        }

        if ($opacity < 0 || $opacity > 100) {
            throw new InvalidArgumentException('Opacity must be between 0 and 100.');
        }

        if ($maxWidthPercent < 1 || $maxWidthPercent > 100) {
            throw new InvalidArgumentException('Maximum watermark width must be between 1 and 100 percent.');
        }

        if ($quality < 0 || $quality > 100) {
            throw new InvalidArgumentException('Quality must be between 0 and 100.');
        }

        if ($width !== null && $width < 1) {
            throw new InvalidArgumentException('Watermark width must be greater than zero.');
        }
    }
}
