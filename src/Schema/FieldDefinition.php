<?php

namespace Mosaic\Schema;

final readonly class FieldDefinition
{
    /**
     * @param  list<string>  $filters
     * @param  array<string, bool>  $visibility
     * @param  list<string>  $creationRules
     * @param  list<string>  $updateRules
     * @param  list<array{value: int|string, label: string}>  $options
     * @param  list<string>  $morphTypes
     * @param  list<FieldDefinition>  $pivotFields
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public string $attribute,
        public string $type,
        public string $label,
        public bool $required,
        public bool $nullable,
        public bool $readonly,
        public bool $conditional,
        public bool $sortable,
        public bool $searchable,
        public array $filters,
        public array $visibility,
        public array $creationRules,
        public array $updateRules,
        public bool $hasDefault = false,
        public int|float|string|bool|null $default = null,
        public ?string $resource = null,
        public array $options = [],
        public array $morphTypes = [],
        public array $pivotFields = [],
        public array $meta = [],
    ) {}

    public function isShownOn(string $context): bool
    {
        return $this->visibility[$context] ?? false;
    }

    public function isToMany(): bool
    {
        return in_array($this->type, ['hasMany', 'belongsToMany', 'morphMany'], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'attribute' => $this->attribute,
            'type' => $this->type,
            'label' => $this->label,
            'required' => $this->required,
            'nullable' => $this->nullable,
            'readonly' => $this->readonly,
            'conditional' => $this->conditional,
            'sortable' => $this->sortable,
            'searchable' => $this->searchable,
            'filters' => $this->filters,
            'visibility' => $this->visibility,
            'rules' => ['creation' => $this->creationRules, 'update' => $this->updateRules],
            ...($this->hasDefault ? ['default' => $this->default] : []),
            ...($this->resource !== null ? ['resource' => $this->resource] : []),
            ...($this->options !== [] ? ['options' => $this->options] : []),
            ...($this->type === 'morphTo' ? ['types' => $this->morphTypes] : []),
            ...($this->type === 'belongsToMany' ? ['pivot_fields' => array_map(fn (self $field): array => $field->toArray(), $this->pivotFields)] : []),
            ...($this->meta !== [] ? ['meta' => $this->meta] : []),
        ];
    }
}
