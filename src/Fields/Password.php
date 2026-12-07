<?php

namespace Mosaic\Fields;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Mosaic\Context;

final class Password extends Field
{
    use Makeable;

    public function __construct(string $attribute, ?string $label = null)
    {
        parent::__construct($attribute, $label);

        $this->onlyOnForms();
    }

    public function type(): string
    {
        return 'password';
    }

    public function isShownOn(Context $context): bool
    {
        return $context->isForm() && parent::isShownOn($context);
    }

    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    public function isFilterable(): bool
    {
        return false;
    }

    public function fill(Model $model, mixed $value): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        $model->setAttribute($this->attribute, Hash::make($value));
    }

    public function rulesForUpdate(Model $model): array
    {
        return ['sometimes', 'nullable', ...$this->typeRules($model), ...$this->rules, ...$this->updateRules];
    }

    protected function typeRules(Model $model): array
    {
        return ['string'];
    }
}
