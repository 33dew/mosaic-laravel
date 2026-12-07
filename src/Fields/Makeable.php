<?php

namespace Mosaic\Fields;

trait Makeable
{
    public static function make(string $attribute, ?string $label = null): static
    {
        return new static($attribute, $label);
    }
}
