<?php

namespace Mosaic\Http\Controllers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Mosaic\Authorization\Authorizer;
use Mosaic\Context;
use Mosaic\Fields\BelongsTo;
use Mosaic\Fields\Field;
use Mosaic\Fields\ToManyField;
use Mosaic\Http\Concerns\ResolvesResources;
use Mosaic\Query\QueryParameters;
use Mosaic\Query\QueryParser;
use Mosaic\Query\ResourceQuery;
use Mosaic\ResourceRegistry;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ExportController
{
    use ResolvesResources;

    public function __construct(
        private readonly ResourceRegistry $registry,
        private readonly Authorizer $authorizer,
        private readonly ResourceQuery $resourceQuery,
    ) {}

    public function __invoke(Request $request): StreamedResponse
    {
        $resource = $this->resource($request);

        if (! $this->authorizer->allowsWithFallback($request, 'export', 'viewAny', $resource::$model)) {
            throw new AuthorizationException;
        }

        $parameters = QueryParser::index($request, $resource);
        $this->authorizer->authorizeIncludes($request, $parameters);

        $query = $resource->newQuery($request);
        $this->resourceQuery->apply($query, $resource, $parameters, $request);

        $fields = array_values(array_filter(
            $resource->fieldsFor($request, Context::Index),
            fn (Field $field): bool => ! $field instanceof ToManyField && $parameters->wantsField($resource::uriKey(), $field->attribute),
        ));
        $max = config()->integer('mosaic.export.max_records');
        $filename = $resource::uriKey().'-'.now()->format('Y-m-d-His').'.csv';

        return new StreamedResponse(function () use ($query, $fields, $parameters, $max): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, array_map(fn (Field $field): string => self::safe($field->label()), $fields), ',', '"', '');

            $count = 0;

            foreach ($query->lazy(500) as $model) {
                if (++$count > $max) {
                    break;
                }

                fputcsv($handle, array_map(fn (Field $field): string => self::safe(self::value($field, $model, $parameters)), $fields), ',', '"', '');
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    private static function value(Field $field, Model $model, QueryParameters $parameters): string
    {
        if ($field instanceof BelongsTo && $parameters->includes($field)) {
            $related = $model->relationLoaded($field->attribute) ? $model->getRelation($field->attribute) : null;
            $title = $related instanceof Model ? $related->getAttribute($field->relatedResource()::$title) : null;

            return is_scalar($title) ? (string) $title : '';
        }

        return $field->exportValue($model);
    }

    private static function safe(string $value): string
    {
        return $value !== '' && ! is_numeric($value) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
