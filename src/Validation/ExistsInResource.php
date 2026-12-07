<?php

namespace Mosaic\Validation;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Mosaic\Resource;

final readonly class ExistsInResource implements ValidationRule
{
    public function __construct(
        private Resource $resource,
        private string $column,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_int($value) && ! is_string($value)) {
            $fail('validation.exists')->translate();

            return;
        }

        $query = $this->resource->newQuery(request());

        if (! $query->where($query->qualifyColumn($this->column), $value)->exists()) {
            $fail('validation.exists')->translate();
        }
    }
}
