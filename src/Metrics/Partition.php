<?php

namespace Mosaic\Metrics;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Partition extends Metric
{
    protected ?string $groupColumn = null;

    /** @var array<array-key, string>|Closure(mixed): string|null */
    protected array|Closure|null $labels = null;

    protected int $limit = 10;

    public function type(): string
    {
        return 'partition';
    }

    public function groupBy(string $column): static
    {
        $this->groupColumn = $column;

        return $this;
    }

    public function groupColumn(): ?string
    {
        return $this->groupColumn;
    }

    /**
     * @param  array<array-key, string>|Closure(mixed): string  $labels
     */
    public function labels(array|Closure $labels): static
    {
        $this->labels = $labels;

        return $this;
    }

    public function limit(int $limit): static
    {
        $this->limit = max(1, $limit);

        return $this;
    }

    /**
     * @param  array<array-key, string>  $labels
     */
    public function defaultLabels(array $labels): static
    {
        $this->labels ??= $labels;

        return $this;
    }

    /**
     * @param  Builder<Model>  $query
     * @return array{items: list<array{key: string|int|null, label: string, value: int|float}>}
     */
    public function calculate(Builder $query, ?int $range, Request $request): array
    {
        if ($this->groupColumn === null) {
            throw new InvalidArgumentException("The partition metric [{$this->key}] needs a group column.");
        }

        if ($range !== null) {
            $query = $this->between($query->clone(), Carbon::now()->subDays($range), Carbon::now());
        }

        $group = $query->qualifyColumn($this->groupColumn);
        $rows = $query->toBase()
            ->select($group.' as mosaic_key')
            ->addSelect($this->aggregateExpression($query)->as('mosaic_value'))
            ->groupBy($group)
            ->orderByDesc('mosaic_value')
            ->limit($this->limit)
            ->get();

        $items = [];

        foreach ($rows as $row) {
            $key = $row->mosaic_key instanceof BackedEnum ? $row->mosaic_key->value : $row->mosaic_key;
            $key = is_int($key) || is_string($key) ? $key : null;
            $items[] = ['key' => $key, 'label' => $this->label($key), 'value' => self::number($row->mosaic_value, $this->aggregate === 'avg')];
        }

        return ['items' => $items];
    }

    private function label(string|int|null $key): string
    {
        if ($this->labels instanceof Closure) {
            return ($this->labels)($key);
        }

        if ($key !== null && is_array($this->labels) && isset($this->labels[$key])) {
            return $this->labels[$key];
        }

        if ($key === null) {
            return '—';
        }

        $label = __(Str::headline((string) $key));

        return is_string($label) ? $label : Str::headline((string) $key);
    }
}
