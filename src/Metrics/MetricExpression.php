<?php

namespace Mosaic\Metrics;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

final readonly class MetricExpression implements Expression
{
    /**
     * @param  'count'|'sum'|'avg'|'min'|'max'|'day'  $function
     */
    private function __construct(
        private string $function,
        private ?string $column,
        private ?string $alias = null,
        private string $driver = '',
    ) {}

    /**
     * @param  'count'|'sum'|'avg'|'min'|'max'  $function
     */
    public static function aggregate(string $function, ?string $column, ?string $alias = null): self
    {
        return new self($function, $function === 'count' ? null : $column, $alias);
    }

    public static function day(string $column, string $driver, ?string $alias = null): self
    {
        return new self('day', $column, $alias, $driver);
    }

    public function as(string $alias): self
    {
        return new self($this->function, $this->column, $alias, $this->driver);
    }

    public function getValue(Grammar $grammar): string
    {
        $column = $this->column === null ? '*' : $grammar->wrap($this->column);

        $sql = match ($this->function) {
            'day' => match ($this->driver) {
                'sqlsrv' => "cast({$column} as date)",
                'pgsql' => "to_char({$column}, 'YYYY-MM-DD')",
                default => "date({$column})",
            },
            default => "{$this->function}({$column})",
        };

        return $this->alias === null ? $sql : $sql.' as '.$grammar->wrap($this->alias);
    }
}
