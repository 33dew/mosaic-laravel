<?php

namespace Mosaic\Fields;

use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date as DateFactory;
use Mosaic\Exceptions\InvalidFilterValue;
use Mosaic\Query\FilterOperator;
use Throwable;

final class DateTime extends Field
{
    use Makeable;

    public function type(): string
    {
        return 'datetime';
    }

    public function filterOperators(): array
    {
        return [FilterOperator::Eq, FilterOperator::Neq, FilterOperator::Gt, FilterOperator::Gte, FilterOperator::Lt, FilterOperator::Lte, FilterOperator::Null];
    }

    public function parseFilterValue(string $value): CarbonInterface
    {
        try {
            return $this->toAppTimezone($value);
        } catch (Throwable) {
            throw new InvalidFilterValue(__('mosaic::messages.expected_datetime'));
        }
    }

    public function fill(Model $model, mixed $value): void
    {
        $model->setAttribute($this->attribute, is_string($value) ? $this->toAppTimezone($value) : $value);
    }

    protected function serialize(mixed $value): mixed
    {
        return $value instanceof DateTimeInterface ? DateFactory::instance($value)->utc()->toIso8601ZuluString() : $value;
    }

    protected function typeRules(Model $model): array
    {
        return ['date'];
    }

    private function toAppTimezone(string $value): CarbonInterface
    {
        return DateFactory::parse($value)->setTimezone(config()->string('app.timezone'));
    }
}
