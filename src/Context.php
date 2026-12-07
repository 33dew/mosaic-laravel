<?php

namespace Mosaic;

enum Context: string
{
    case Index = 'index';
    case Detail = 'detail';
    case Creation = 'creation';
    case Update = 'update';

    public function isForm(): bool
    {
        return $this === self::Creation || $this === self::Update;
    }
}
