<?php

namespace Mosaic\Schema;

final readonly class ActionDefinition
{
    /**
     * @param  list<FieldDefinition>  $fields
     */
    public function __construct(
        public string $key,
        public string $name,
        public bool $bulk,
        public bool $single,
        public ?string $confirmation,
        public bool $conditional,
        public array $fields,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'bulk' => $this->bulk,
            'single' => $this->single,
            'confirmation' => $this->confirmation,
            'conditional' => $this->conditional,
            'fields' => array_map(fn (FieldDefinition $field): array => $field->toArray(), $this->fields),
        ];
    }
}
