<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Model;
use Mosaic\Exceptions\InvalidFilterValue;
use Mosaic\Query\FilterOperator;

final class Number extends Field
{
    use Makeable;

    private bool $integer = false;

    public function integer(bool $integer = true): self
    {
        $this->integer = $integer;

        return $this;
    }

    public function type(): string
    {
        return $this->integer ? 'integer' : 'number';
    }

    public function filterOperators(): array
    {
        return FilterOperator::comparison();
    }

    public function parseFilterValue(string $value): int|float
    {
        if ($this->integer ? filter_var($value, FILTER_VALIDATE_INT) === false : ! is_numeric($value)) {
            throw new InvalidFilterValue(__($this->integer ? 'mosaic::messages.expected_integer' : 'mosaic::messages.expected_number'));
        }

        return $this->integer ? (int) $value : (float) $value;
    }

    protected function serialize(mixed $value): int|float|null
    {
        if (! is_numeric($value)) {
            return null;
        }

        return $this->integer ? (int) $value : $value + 0;
    }

    protected function typeRules(Model $model): array
    {
        return [$this->integer ? 'integer' : 'numeric'];
    }
}
