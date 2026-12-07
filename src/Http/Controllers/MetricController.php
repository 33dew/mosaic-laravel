<?php

namespace Mosaic\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Mosaic\Authorization\Authorizer;
use Mosaic\Exceptions\InvalidQueryException;
use Mosaic\Fields\Enum;
use Mosaic\Http\Concerns\ResolvesResources;
use Mosaic\Metrics\Metric;
use Mosaic\Metrics\Partition;
use Mosaic\Resource;
use Mosaic\ResourceRegistry;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class MetricController
{
    use ResolvesResources;

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly Authorizer $authorizer,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $resource = $this->resource($request);
        $this->authorizer->authorize($request, 'viewAny', $resource::$model);

        $key = $request->route('metric');
        $metric = (is_string($key) ? $resource->findMetric($request, $key) : null) ?? throw new NotFoundHttpException;

        if ($metric instanceof Partition) {
            $this->labelEnumGroups($request, $resource, $metric);
        }

        return new JsonResponse(['data' => $metric->resolve($resource->newQuery($request), $this->range($request, $metric), $request)]);
    }

    private function range(Request $request, Metric $metric): ?int
    {
        $value = $request->query('range');
        $ranges = $metric->availableRanges();

        if ($value === null) {
            return $metric->defaultRange();
        }

        $range = is_string($value) && ctype_digit($value) ? (int) $value : null;

        if ($range === null || ! in_array($range, $ranges, true)) {
            throw InvalidQueryException::single('range', __('mosaic::messages.metric_range', ['allowed' => $ranges === [] ? '—' : implode(', ', $ranges)]));
        }

        return $range;
    }

    private function labelEnumGroups(Request $request, Resource $resource, Partition $metric): void
    {
        $column = $metric->groupColumn();
        $field = $column === null ? null : $resource->visibleField($request, $column);

        if ($field instanceof Enum) {
            $labels = [];

            foreach ($field->labeledOptions() as $option) {
                $labels[$option['value']] = $option['label'];
            }

            $metric->defaultLabels($labels);
        }
    }
}
