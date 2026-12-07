<?php

namespace Mosaic\Metrics;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class Value extends Metric
{
    public function type(): string
    {
        return 'value';
    }

    /**
     * @param  Builder<Model>  $query
     * @return array{value: int|float, previous: int|float|null}
     */
    public function calculate(Builder $query, ?int $range, Request $request): array
    {
        if ($range === null) {
            return ['value' => $this->aggregateValue($query), 'previous' => null];
        }

        $now = Carbon::now();
        $start = $now->copy()->subDays($range);

        return [
            'value' => $this->aggregateValue($this->between($query->clone(), $start, $now)),
            'previous' => $this->aggregateValue($this->between($query->clone(), $start->copy()->subDays($range), $start->copy()->subSecond())),
        ];
    }
}
