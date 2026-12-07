<?php

namespace Mosaic\Fields;

use Mosaic\Query\FilterOperator;

final class Id extends Field
{
    public function __construct(string $attribute = 'id', ?string $label = null)
    {
        parent::__construct($attribute, $label ?? 'ID');

        $this->sortable = true;
        $this->readonly = true;
        $this->exceptOnForms();
    }

    public static function make(string $attribute = 'id', ?string $label = null): self
    {
        return new self($attribute, $label);
    }

    public function type(): string
    {
        return 'id';
    }

    public function filterOperators(): array
    {
        return [FilterOperator::Eq, FilterOperator::Neq, FilterOperator::Gt, FilterOperator::Gte, FilterOperator::Lt, FilterOperator::Lte, FilterOperator::In, FilterOperator::Nin];
    }
}
