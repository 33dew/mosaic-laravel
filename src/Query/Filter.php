<?php

namespace Mosaic\Query;

use Mosaic\Fields\Field;

final readonly class Filter
{
    public function __construct(
        public Field $field,
        public FilterOperator $operator,
        public mixed $value,
    ) {}
}
