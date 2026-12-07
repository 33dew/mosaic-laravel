<?php

namespace Mosaic\Query;

use Mosaic\Fields\Field;

final readonly class Sort
{
    /**
     * @param  'asc'|'desc'  $direction
     */
    public function __construct(
        public Field $field,
        public string $direction,
    ) {}
}
