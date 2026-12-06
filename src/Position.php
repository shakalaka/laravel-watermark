<?php

declare(strict_types=1);

namespace Ptuzov\Watermark;

enum Position: string
{
    case TopLeft = 'top-left';
    case TopCenter = 'top-center';
    case TopRight = 'top-right';
    case CenterLeft = 'center-left';
    case Center = 'center';
    case CenterRight = 'center-right';
    case BottomLeft = 'bottom-left';
    case BottomCenter = 'bottom-center';
    case BottomRight = 'bottom-right';

    /** @return array{int, int} */
    public function coordinates(int $width, int $height, int $margin): array
    {
        return [
            match ($this) {
                self::TopLeft, self::CenterLeft, self::BottomLeft => $margin,
                self::TopCenter, self::Center, self::BottomCenter => intdiv($width, 2),
                self::TopRight, self::CenterRight, self::BottomRight => $width - $margin,
            },
            match ($this) {
                self::TopLeft, self::TopCenter, self::TopRight => $margin,
                self::CenterLeft, self::Center, self::CenterRight => intdiv($height, 2),
                self::BottomLeft, self::BottomCenter, self::BottomRight => $height - $margin,
            },
        ];
    }
}
