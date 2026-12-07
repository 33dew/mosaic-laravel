<?php

namespace Mosaic\Metrics;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;

abstract class Metric
{
    /** @var 'count'|'sum'|'avg'|'min'|'max' */
    protected string $aggregate = 'count';

    protected ?string $column = null;

    protected ?string $dateColumn = null;

    /** @var list<int> */
    protected array $ranges = [];

    protected ?string $format = null;

    protected int|float $divisor = 1;

    protected ?string $prefix = null;

    protected ?string $suffix = null;

    protected bool $dashboard = false;

    protected ?Closure $seeCallback = null;

    protected ?Closure $queryCallback = null;

    final public function __construct(
        public readonly string $key,
        public readonly string $name,
    ) {}

    public static function make(string $key, ?string $name = null): static
    {
        return new static(Str::slug(Str::snake($key)), $name ?? Str::headline($key));
    }

    abstract public function type(): string;

    /**
     * @param  Builder<Model>  $query
     * @return array<string, mixed>
     */
    abstract public function calculate(Builder $query, ?int $range, Request $request): array;

    public function count(): static
    {
        return $this->aggregate('count', null);
    }

    public function sum(string $column): static
    {
        return $this->aggregate('sum', $column);
    }

    public function average(string $column): static
    {
        return $this->aggregate('avg', $column);
    }

    public function min(string $column): static
    {
        return $this->aggregate('min', $column);
    }

    public function max(string $column): static
    {
        return $this->aggregate('max', $column);
    }

    public function dateColumn(string $column): static
    {
        $this->dateColumn = $column;

        if ($this->ranges === []) {
            $this->ranges = [30, 90, 365];
        }

        return $this;
    }

    /**
     * @param  list<int>  $days
     */
    public function ranges(array $days): static
    {
        foreach ($days as $day) {
            if ($day < 1) {
                throw new InvalidArgumentException('Metric ranges must be positive numbers of days.');
            }
        }

        $this->ranges = array_values(array_unique($days));

        return $this;
    }

    public function format(string $format): static
    {
        $this->format = $format;

        return $this;
    }

    public function divideBy(int|float $divisor): static
    {
        if ($divisor == 0) {
            throw new InvalidArgumentException('Metric values cannot be divided by zero.');
        }

        $this->divisor = $divisor;

        return $this;
    }

    public function prefix(string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    public function suffix(string $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    public function onDashboard(bool $dashboard = true): static
    {
        $this->dashboard = $dashboard;

        return $this;
    }

    /**
     * @param  Closure(Request): bool  $callback
     */
    public function canSee(Closure $callback): static
    {
        $this->seeCallback = $callback;

        return $this;
    }

    /**
     * @param  Closure(Builder<Model>, Request): mixed  $callback
     */
    public function query(Closure $callback): static
    {
        $this->queryCallback = $callback;

        return $this;
    }

    public function isVisible(Request $request): bool
    {
        return $this->seeCallback === null || ($this->seeCallback)($request) === true;
    }

    public function hasVisibilityCallback(): bool
    {
        return $this->seeCallback !== null;
    }

    public function isOnDashboard(): bool
    {
        return $this->dashboard;
    }

    /**
     * @return list<int>
     */
    public function availableRanges(): array
    {
        return $this->dateColumn === null ? [] : $this->ranges;
    }

    public function defaultRange(): ?int
    {
        return $this->availableRanges()[0] ?? null;
    }

    /**
     * @return array{format: string|null, prefix: string|null, suffix: string|null}
     */
    public function display(): array
    {
        return ['format' => $this->format, 'prefix' => $this->prefix, 'suffix' => $this->suffix];
    }

    /**
     * @param  Builder<Model>  $query
     * @return array<string, mixed>
     */
    final public function resolve(Builder $query, ?int $range, Request $request): array
    {
        if ($this->queryCallback !== null) {
            ($this->queryCallback)($query, $request);
        }

        $result = $this->calculate($query, $range, $request);

        if ($this->divisor != 1) {
            foreach ($result as $key => $value) {
                $result[$key] = $this->scale($key, $value);
            }
        }

        return ['type' => $this->type(), 'range' => $range, ...$result];
    }

    private function scale(int|string $key, mixed $value): mixed
    {
        if (is_array($value)) {
            foreach ($value as $child => $item) {
                $value[$child] = $this->scale($child, $item);
            }

            return $value;
        }

        return in_array($key, ['value', 'previous'], true) && (is_int($value) || is_float($value))
            ? round($value / $this->divisor, 2)
            : $value;
    }

    /**
     * @param  'count'|'sum'|'avg'|'min'|'max'  $function
     */
    private function aggregate(string $function, ?string $column): static
    {
        $this->aggregate = $function;
        $this->column = $column;

        return $this;
    }

    /**
     * @param  Builder<Model>  $query
     */
    protected function aggregateValue(Builder $query): int|float
    {
        $value = match ($this->aggregate) {
            'count' => $query->count(),
            default => $query->aggregate($this->aggregate, [$query->qualifyColumn($this->column ?? 'id')]),
        };

        return self::number($value, $this->aggregate === 'avg');
    }

    /**
     * @param  Builder<Model>  $query
     */
    protected function aggregateExpression(Builder $query): MetricExpression
    {
        return MetricExpression::aggregate($this->aggregate, $query->qualifyColumn($this->column ?? 'id'));
    }

    /**
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    protected function between(Builder $query, Carbon $from, Carbon $to): Builder
    {
        return $query->whereBetween($query->qualifyColumn($this->dateColumn ?? ''), [$from, $to]);
    }

    protected static function number(mixed $value, bool $fraction = false): int|float
    {
        if (! is_numeric($value)) {
            return 0;
        }

        $number = $value + 0;

        return $fraction || is_float($number) ? round((float) $number, 2) : $number;
    }
}
