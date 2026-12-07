<?php

namespace Mosaic\Http;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Mosaic\Exceptions\InvalidQueryException;
use Mosaic\Query\QueryParameters;
use UnexpectedValueException;

final class ListResponder
{
    /**
     * @param  Builder<Model>|Relation<Model, Model, mixed>  $source
     * @param  Closure(Model): array<string, mixed>  $serialize
     */
    public function respond(Builder|Relation $source, QueryParameters $parameters, Request $request, Closure $serialize): JsonResponse
    {
        if ($parameters->cursorMode) {
            try {
                $paginator = $source->cursorPaginate($parameters->pageSize, ['*'], 'cursor', $parameters->cursor);
            } catch (UnexpectedValueException) {
                throw InvalidQueryException::single('page.cursor', __('mosaic::messages.cursor_invalid'));
            }

            $next = $paginator->nextCursor()?->encode();
            $previous = $paginator->previousCursor()?->encode();

            return new JsonResponse([
                'data' => array_map($serialize, self::models($paginator->items())),
                'meta' => [
                    'per_page' => $parameters->pageSize,
                    'next_cursor' => $next,
                    'prev_cursor' => $previous,
                ],
                'links' => [
                    'prev' => $previous === null ? null : $this->pageUrl($request, $parameters, ['cursor' => $previous]),
                    'next' => $next === null ? null : $this->pageUrl($request, $parameters, ['cursor' => $next]),
                ],
            ]);
        }

        $paginator = $source->paginate($parameters->pageSize, ['*'], 'page', $parameters->pageNumber);

        $current = $paginator->currentPage();
        $last = $paginator->lastPage();

        return new JsonResponse([
            'data' => array_map($serialize, self::models($paginator->items())),
            'meta' => [
                'current_page' => $current,
                'per_page' => $parameters->pageSize,
                'total' => $paginator->total(),
                'last_page' => $last,
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'links' => [
                'first' => $this->pageUrl($request, $parameters, ['number' => 1]),
                'prev' => $current > 1 ? $this->pageUrl($request, $parameters, ['number' => $current - 1]) : null,
                'next' => $current < $last ? $this->pageUrl($request, $parameters, ['number' => $current + 1]) : null,
                'last' => $this->pageUrl($request, $parameters, ['number' => $last]),
            ],
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $items
     * @return list<Model>
     */
    private static function models(array $items): array
    {
        return array_values(array_filter($items, fn (mixed $item): bool => $item instanceof Model));
    }

    /**
     * @param  array<string, int|string>  $page
     */
    private function pageUrl(Request $request, QueryParameters $parameters, array $page): string
    {
        return $request->fullUrlWithQuery(['page' => ['size' => $parameters->pageSize, ...$page]]);
    }
}
