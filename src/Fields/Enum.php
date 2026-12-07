<?php

namespace Mosaic\Fields;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Mosaic\Exceptions\InvalidFilterValue;
use Mosaic\Query\FilterOperator;
use ReflectionEnum;

final class Enum extends Field
{
    /**
     * @param  class-string<BackedEnum>  $enum
     */
    public function __construct(string $attribute, public readonly string $enum, ?string $label = null)
    {
        parent::__construct($attribute, $label);
    }

    /**
     * @param  class-string<BackedEnum>  $enum
     */
    public static function make(string $attribute, string $enum, ?string $label = null): self
    {
        return new self($attribute, $enum, $label);
    }

    public function type(): string
    {
        return 'enum';
    }

    /**
     * @return list<int|string>
     */
    public function options(): array
    {
        return array_map(fn (BackedEnum $case): int|string => $case->value, $this->enum::cases());
    }

    /**
     * @return list<array{value: int|string, label: string}>
     */
    public function labeledOptions(): array
    {
        return array_map(function (BackedEnum $case): array {
            $label = method_exists($case, 'label') && is_string($custom = $case->label()) ? $custom : Str::headline($case->name);
            $translated = __($label);

            return ['value' => $case->value, 'label' => is_string($translated) ? $translated : $label];
        }, $this->enum::cases());
    }

    public function filterOperators(): array
    {
        return FilterOperator::equality();
    }

    public function parseFilterValue(string $value): int|string
    {
        $backing = (new ReflectionEnum($this->enum))->getBackingType();
        $isInt = $backing !== null && (string) $backing === 'int';

        if ($isInt && filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new InvalidFilterValue(__('mosaic::messages.expected_one_of', ['allowed' => implode(', ', $this->options())]));
        }

        $case = $this->enum::tryFrom($isInt ? (int) $value : $value);

        if ($case === null) {
            throw new InvalidFilterValue(__('mosaic::messages.expected_one_of', ['allowed' => implode(', ', $this->options())]));
        }

        return $case->value;
    }

    protected function serialize(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }

    protected function typeRules(Model $model): array
    {
        return [Rule::enum($this->enum)];
    }
}
