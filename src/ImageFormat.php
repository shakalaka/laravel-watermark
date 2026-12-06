<?php

declare(strict_types=1);

namespace Ptuzov\Watermark;

enum ImageFormat: string
{
    case Jpeg = 'jpeg';
    case Png = 'png';
    case Webp = 'webp';

    public function mimeType(): string
    {
        return 'image/'.$this->value;
    }
}
