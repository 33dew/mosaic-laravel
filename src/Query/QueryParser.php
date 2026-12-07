<?php

namespace Mosaic\Query;

use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Mosaic\Exceptions\InvalidFilterValue;
use Mosaic\Exceptions\InvalidQueryException;
use Mosaic\Fields\BelongsTo;
use Mosaic\Fields\Field;
use Mosaic\Resource;

final class QueryParser
{
    /** @var array<string, list<string>> */
    private array $errors = [];

    private function __construct(
        private readonly Request $request,
        private readonly Resource $resource,
    ) {}

    public static function index(Request $request, Resource $resource): QueryParameters
    {
        $parser = new self($request, $resource);

        $includes = $parser->parseIncludes();
        $fields = $parser->parseFields($includes);
        $sorts = $parser->parseSorts();
        [$filters, $trashed] = $parser->parseFilters();
        $search = $parser->parseSearch();
        [$pageSize, $pageNumber, $cursorMode, $cursor] = $parser->parsePage();
        $abilities = $parser->parseAbilities();

        if ($cursorMode) {
            foreach ($sorts as $sort) {
                if ($sort->field->isNullable()) {
                    $parser->errors['page.cursor'][] = __('mosaic::messages.cursor_nullable_sort', ['field' => $sort->field->attribute]);
                }
            }
        }

        $parser->throwIfInvalid();

        return new QueryParameters($includes, $fields, $sorts, $filters, $search, $pageSize, $pageNumber, $cursorMode, $cursor, $trashed, $abilities);
    }

    public static function record(Request $request, Resource $resource): QueryParameters
    {
        $parser = new self($request, $resource);

        $includes = $parser->parseIncludes();
        $fields = $parser->parseFields($includes);
        $abilities = $parser->parseAbilities();

        $parser->throwIfInvalid();

        return new QueryParameters(includes: $includes, fields: $fields, abilities: $abilities);
    }

    /**
     * @return list<BelongsTo>
     */
    private function parseIncludes(): array
    {
        $names = $this->list('include');
        $allowed = array_values(array_filter(
            $this->visibleFields(),
            fn (Field $field): bool => $field instanceof BelongsTo,
        ));
        $includes = [];

        foreach ($names as $name) {
            $field = $this->find($allowed, $name);

            if (! $field instanceof BelongsTo) {
                $this->error('include', 'include_not_allowed', ['name' => $name], $allowed);

                continue;
            }

            $includes[$field->attribute] = $field;
        }

        return array_values($includes);
    }

    /**
     * @param  list<BelongsTo>  $includes
     * @return array<string, list<string>>
     */
    private function parseFields(array $includes): array
    {
        $value = $this->request->query('fields');

        if ($value === null) {
            return [];
        }

        if (is_string($value)) {
            $value = [$this->resource::uriKey() => $value];
        }

        $resources = [$this->resource::uriKey() => $this->resource];

        foreach ($includes as $include) {
            $related = $include->relatedResource();
            $resources[$related::uriKey()] = $related;
        }

        $fields = [];

        foreach ($value as $uriKey => $list) {
            $uriKey = (string) $uriKey;
            $resource = $resources[$uriKey] ?? null;

            if ($resource === null || ! is_string($list)) {
                $this->errors["fields.{$uriKey}"][] = __('mosaic::messages.fields_resource_not_allowed', ['resource' => $uriKey, 'allowed' => implode(', ', array_keys($resources))]);

                continue;
            }

            $available = $this->visibleFields($resource);
            $fields[$uriKey] = [];

            foreach (self::split($list) as $name) {
                if ($this->find($available, $name) === null) {
                    $this->error("fields.{$uriKey}", 'field_not_allowed', ['name' => $name], $available);

                    continue;
                }

                $fields[$uriKey][] = $name;
            }
        }

        return $fields;
    }

    /**
     * @return list<Sort>
     */
    private function parseSorts(): array
    {
        $allowed = array_values(array_filter($this->visibleFields(), fn (Field $field): bool => $field->isSortable()));
        $sorts = [];

        foreach ($this->list('sort') as $name) {
            $direction = str_starts_with($name, '-') ? 'desc' : 'asc';
            $attribute = ltrim($name, '-');
            $field = $this->find($allowed, $attribute);

            if ($field === null) {
                $this->error('sort', 'sort_not_allowed', ['name' => $attribute], $allowed);

                continue;
            }

            $sorts[$attribute] ??= new Sort($field, $direction);
        }

        return array_values($sorts);
    }

    /**
     * @return array{list<Filter>, TrashedFilter|null}
     */
    private function parseFilters(): array
    {
        $value = $this->request->query('filter');

        if ($value === null) {
            return [[], null];
        }

        if (! is_array($value)) {
            $this->errors['filter'][] = __('mosaic::messages.filter_keyed');

            return [[], null];
        }

        $allowed = array_values(array_filter($this->visibleFields(), fn (Field $field): bool => $field->isFilterable()));
        $filters = [];
        $trashed = null;

        foreach ($value as $attribute => $condition) {
            $attribute = (string) $attribute;

            if ($attribute === 'trashed' && $this->resource::softDeletes()) {
                $trashed = is_string($condition) ? TrashedFilter::tryFrom($condition) : null;

                if ($trashed === null) {
                    $this->errors['filter.trashed'][] = __('mosaic::messages.filter_trashed');
                }

                continue;
            }

            $field = $this->find($allowed, $attribute);

            if ($field === null) {
                $this->error("filter.{$attribute}", 'filter_not_allowed', ['name' => $attribute], $allowed);

                continue;
            }

            if (is_string($condition)) {
                $operator = str_contains($condition, ',') && in_array(FilterOperator::In, $field->filterOperators(), true)
                    ? FilterOperator::In
                    : FilterOperator::Eq;
                $condition = [$operator->value => $condition];
            }

            if (! is_array($condition)) {
                $this->errors["filter.{$attribute}"][] = __('mosaic::messages.filter_value');

                continue;
            }

            foreach ($condition as $operatorName => $raw) {
                $filter = $this->parseFilter($field, (string) $operatorName, $raw);

                if ($filter !== null) {
                    $filters[] = $filter;
                }
            }
        }

        return [$filters, $trashed];
    }

    private function parseFilter(Field $field, string $operatorName, mixed $raw): ?Filter
    {
        $key = "filter.{$field->attribute}";
        $operators = $field->filterOperators();
        $operator = FilterOperator::tryFrom($operatorName);

        if ($operator === null || ! in_array($operator, $operators, true)) {
            $this->errors[$key][] = __('mosaic::messages.operator_not_allowed', ['operator' => $operatorName, 'allowed' => implode(', ', array_map(fn (FilterOperator $operator): string => $operator->value, $operators))]);

            return null;
        }

        if (! is_string($raw)) {
            $this->errors[$key][] = __('mosaic::messages.operator_value', ['operator' => $operatorName]);

            return null;
        }

        try {
            $value = match (true) {
                $operator === FilterOperator::Null => Field::parseBoolean($raw),
                $operator === FilterOperator::Like => $raw,
                $operator->isList() => array_map(fn (string $item): mixed => $field->parseFilterValue($item), self::split($raw)),
                default => $field->parseFilterValue($raw),
            };
        } catch (InvalidFilterValue $exception) {
            $this->errors[$key][] = $exception->getMessage();

            return null;
        }

        if ($operator->isList() && $value === []) {
            $this->errors[$key][] = __('mosaic::messages.values_empty');

            return null;
        }

        return new Filter($field, $operator, $value);
    }

    private function parseAbilities(): bool
    {
        $value = $this->request->query('abilities');

        if ($value === null) {
            return false;
        }

        if (! in_array($value, ['1', 'true', '0', 'false'], true)) {
            $this->errors['abilities'][] = __('mosaic::messages.abilities');

            return false;
        }

        return $value === '1' || $value === 'true';
    }

    private function parseSearch(): ?string
    {
        $value = $this->request->query('search');

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            $this->errors['search'][] = __('mosaic::messages.search_string');

            return null;
        }

        $value = trim($value);
        $max = config()->integer('mosaic.search.max_length');

        if ($value === '') {
            return null;
        }

        if (mb_strlen($value) > $max) {
            $this->errors['search'][] = __('mosaic::messages.search_length', ['max' => $max]);

            return null;
        }

        $searchable = array_filter($this->visibleFields(), fn (Field $field): bool => $field->isSearchable());

        if ($searchable === []) {
            $this->errors['search'][] = __('mosaic::messages.not_searchable');

            return null;
        }

        return $value;
    }

    /**
     * @return array{int, int, bool, Cursor|null}
     */
    private function parsePage(): array
    {
        $max = config()->integer('mosaic.pagination.max_size');
        $size = $this->resource::pageSize();
        $value = $this->request->query('page');

        if ($value === null) {
            return [$size, 1, false, null];
        }

        if (! is_array($value)) {
            $this->errors['page'][] = __('mosaic::messages.page_keyed');

            return [$size, 1, false, null];
        }

        if (array_key_exists('size', $value)) {
            $parsed = self::positiveInteger($value['size']);

            if ($parsed === null || $parsed > $max) {
                $this->errors['page.size'][] = __('mosaic::messages.page_size', ['max' => $max]);
            } else {
                $size = $parsed;
            }
        }

        if (array_key_exists('cursor', $value)) {
            if (array_key_exists('number', $value)) {
                $this->errors['page'][] = __('mosaic::messages.page_combined');
            }

            $encoded = $value['cursor'];

            if ($encoded === null || $encoded === '') {
                return [$size, 1, true, null];
            }

            $cursor = is_string($encoded) ? Cursor::fromEncoded($encoded) : null;

            if ($cursor === null) {
                $this->errors['page.cursor'][] = __('mosaic::messages.cursor_invalid');
            }

            return [$size, 1, true, $cursor];
        }

        $number = 1;

        if (array_key_exists('number', $value)) {
            $parsed = self::positiveInteger($value['number']);

            if ($parsed === null) {
                $this->errors['page.number'][] = __('mosaic::messages.page_number');
            } else {
                $number = $parsed;
            }
        }

        return [$size, $number, false, null];
    }

    /**
     * @return list<Field>
     */
    private function visibleFields(?Resource $resource = null): array
    {
        $resource ??= $this->resource;

        return array_values(array_filter(
            $resource->resolvedFields(),
            fn (Field $field): bool => $field->isVisible($this->request),
        ));
    }

    /**
     * @param  list<Field>  $fields
     */
    private function find(array $fields, string $attribute): ?Field
    {
        foreach ($fields as $field) {
            if ($field->attribute === $attribute) {
                return $field;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function list(string $parameter): array
    {
        $value = $this->request->query($parameter);

        if ($value === null) {
            return [];
        }

        if (! is_string($value)) {
            $this->errors[$parameter][] = __('mosaic::messages.comma_list', ['parameter' => $parameter]);

            return [];
        }

        return self::split($value);
    }

    /**
     * @param  array<string, string>  $replace
     * @param  list<Field>  $allowed
     */
    private function error(string $key, string $message, array $replace, array $allowed): void
    {
        $names = array_map(fn (Field $field): string => $field->attribute, $allowed);
        $replace['allowed'] = $names === [] ? __('mosaic::messages.none') : implode(', ', $names);

        $this->errors[$key][] = __('mosaic::messages.'.$message, $replace);
    }

    private function throwIfInvalid(): void
    {
        if ($this->errors !== []) {
            throw new InvalidQueryException($this->errors);
        }
    }

    /**
     * @return list<string>
     */
    private static function split(string $value): array
    {
        return array_values(array_filter(array_map(trim(...), explode(',', $value)), fn (string $item): bool => $item !== ''));
    }

    private static function positiveInteger(mixed $value): ?int
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $parsed === false ? null : $parsed;
    }
}
