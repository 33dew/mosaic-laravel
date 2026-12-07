<?php

namespace Mosaic\Tests\Fixtures;

enum PostStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Archived => 'Archived (hidden)',
            default => ucfirst($this->value),
        };
    }
}
