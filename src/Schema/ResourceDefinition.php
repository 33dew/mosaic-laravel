<?php

namespace Mosaic\Schema;

final readonly class ResourceDefinition
{
    /**
     * @param  'integer'|'string'  $keyType
     * @param  list<FieldDefinition>  $fields
     * @param  list<ActionDefinition>  $actions
     * @param  list<MetricDefinition>  $metrics
     * @param  array{view_any: bool, create: bool, export: bool}|null  $abilities
     */
    public function __construct(
        public string $key,
        public string $typeName,
        public string $label,
        public string $singularLabel,
        public string $title,
        public string $keyType,
        public ?string $defaultSort,
        public int $perPage,
        public bool $softDeletes,
        public bool $searchable,
        public array $fields,
        public array $actions,
        public array $metrics,
        public bool $globallySearchable,
        public ?array $abilities,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'type_name' => $this->typeName,
            'label' => $this->label,
            'singular_label' => $this->singularLabel,
            'title' => $this->title,
            'key_type' => $this->keyType,
            'default_sort' => $this->defaultSort,
            'per_page' => $this->perPage,
            'soft_deletes' => $this->softDeletes,
            'searchable' => $this->searchable,
            'fields' => array_map(fn (FieldDefinition $field): array => $field->toArray(), $this->fields),
            'actions' => array_map(fn (ActionDefinition $action): array => $action->toArray(), $this->actions),
            'metrics' => array_map(fn (MetricDefinition $metric): array => $metric->toArray(), $this->metrics),
            'globally_searchable' => $this->globallySearchable,
            'abilities' => $this->abilities,
        ];
    }
}
