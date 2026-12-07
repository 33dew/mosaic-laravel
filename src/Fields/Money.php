<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Mosaic\Exceptions\InvalidFilterValue;
use Mosaic\Query\FilterOperator;

final class Money extends Field
{
    use Makeable;

    private string $currency = 'USD';

    private int $decimals = 2;

    public function currency(string $currency): self
    {
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException("[{$currency}] is not an ISO 4217 currency code.");
        }

        $this->currency = $currency;

        return $this;
    }

    public function decimals(int $decimals): self
    {
        if ($decimals < 0 || $decimals > 4) {
            throw new InvalidArgumentException('Money fields support between 0 and 4 decimal places.');
        }

        $this->decimals = $decimals;

        return $this;
    }

    public function type(): string
    {
        return 'money';
    }

    public function schemaMeta(): array
    {
        return ['currency' => $this->currency, 'decimals' => $this->decimals];
    }

    public function filterOperators(): array
    {
        return FilterOperator::comparison();
    }

    public function parseFilterValue(string $value): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new InvalidFilterValue(__('mosaic::messages.expected_integer'));
        }

        return (int) $value;
    }

    public function exportValue(Model $model): string
    {
        $value = $this->serialize($model->getAttribute($this->attribute));

        if ($value === null) {
            return '';
        }

        $scale = 10 ** $this->decimals;
        $major = intdiv(abs($value), $scale);
        $minor = abs($value) % $scale;
        $fraction = $this->decimals > 0 ? '.'.str_pad((string) $minor, $this->decimals, '0', STR_PAD_LEFT) : '';

        return ($value < 0 ? '-' : '').$major.$fraction;
    }

    protected function serialize(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    protected function typeRules(Model $model): array
    {
        return ['integer'];
    }
}
