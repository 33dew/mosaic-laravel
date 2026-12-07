<?php

namespace Mosaic\Schema;

use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Mosaic\Validation\ExistsInResource;
use Stringable;

final class RuleDescriber
{
    /**
     * @param  list<mixed>  $rules
     * @return list<string>
     */
    public static function describe(array $rules): array
    {
        $described = [];

        foreach ($rules as $rule) {
            foreach (self::describeRule($rule) as $name) {
                $described[] = $name;
            }
        }

        return array_values(array_unique($described));
    }

    /**
     * @return list<string>
     */
    private static function describeRule(mixed $rule): array
    {
        return match (true) {
            is_string($rule) => array_values(array_map(self::withoutStorage(...), array_filter(explode('|', $rule), fn (string $part): bool => $part !== ''))),
            $rule instanceof Unique => ['unique'],
            $rule instanceof Exists, $rule instanceof ExistsInResource => ['exists'],
            $rule instanceof Enum => ['enum'],
            $rule instanceof Stringable => [self::withoutStorage((string) $rule)],
            default => [],
        };
    }

    private static function withoutStorage(string $rule): string
    {
        $name = strtolower(explode(':', $rule, 2)[0]);

        return in_array($name, ['unique', 'exists'], true) ? $name : $rule;
    }
}
