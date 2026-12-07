<?php

namespace Mosaic\Metrics;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

class Trend extends Metric
{
    public function type(): string
    {
        return 'trend';
    }

    /**
     * @param  Builder<Model>  $query
     * @return array{value: int|float, series: list<array{date: string, value: int|float}>}
     */
    public function calculate(Builder $query, ?int $range, Request $request): array
    {
        if ($range === null || $this->dateColumn === null) {
            throw new InvalidArgumentException("The trend metric [{$this->key}] needs a date column.");
        }

        $start = Carbon::today()->subDays($range - 1);
        $day = $this->dayExpression($query, $this->dateColumn);

        /** @var array<string, mixed> $rows */
        $rows = $this->between($query->clone(), $start, Carbon::now())
            ->toBase()
            ->select([$day->as('mosaic_day'), $this->aggregateExpression($query)->as('mosaic_value')])
            ->groupBy($day)
            ->pluck('mosaic_value', 'mosaic_day')
            ->all();

        $series = [];

        for ($date = $start->copy(); $date->lte(Carbon::today()); $date->addDay()) {
            $series[] = ['date' => $date->toDateString(), 'value' => self::number($rows[$date->toDateString()] ?? 0, $this->aggregate === 'avg')];
        }

        return [
            'value' => $this->aggregateValue($this->between($query->clone(), $start, Carbon::now())),
            'series' => $series,
        ];
    }

    /**
     * @param  Builder<Model>  $query
     */
    private function dayExpression(Builder $query, string $column): MetricExpression
    {
        return MetricExpression::day($query->qualifyColumn($column), $query->getModel()->getConnection()->getDriverName());
    }
}
