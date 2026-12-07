<?php

namespace Mosaic\Query;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Grammar;

final readonly class Like implements Expression
{
    private function __construct(
        private string $column,
        private string $operator,
    ) {}

    /**
     * @param  Builder<Model>  $query
     */
    public static function apply(Builder $query, string $column, string $term, string $boolean = 'and'): void
    {
        $connection = $query->getConnection();
        $operator = $connection instanceof Connection && $connection->getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);

        $query->whereRaw(new self($column, $operator), ["%{$escaped}%"], $boolean);
    }

    public function getValue(Grammar $grammar): string
    {
        return $grammar->wrap($this->column)." {$this->operator} ? escape '!'";
    }
}
