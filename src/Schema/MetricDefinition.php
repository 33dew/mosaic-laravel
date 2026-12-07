<?php

namespace Mosaic\Schema;

final readonly class MetricDefinition
{
    /**
     * @param  'value'|'trend'|'partition'|string  $type
     * @param  list<int>  $ranges
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $type,
        public array $ranges,
        public ?int $defaultRange,
        public ?string $format,
        public ?string $prefix,
        public ?string $suffix,
        public bool $dashboard,
        public bool $conditional,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'type' => $this->type,
            'ranges' => $this->ranges,
            'default_range' => $this->defaultRange,
            'format' => $this->format,
            'prefix' => $this->prefix,
            'suffix' => $this->suffix,
            'dashboard' => $this->dashboard,
            'conditional' => $this->conditional,
        ];
    }
}
