<?php

namespace Mosaic\Query;

use LogicException;

enum FilterOperator: string
{
    case Eq = 'eq';
    case Neq = 'neq';
    case Gt = 'gt';
    case Gte = 'gte';
    case Lt = 'lt';
    case Lte = 'lte';
    case In = 'in';
    case Nin = 'nin';
    case Null = 'null';
    case Like = 'like';

    public function isList(): bool
    {
        return $this === self::In || $this === self::Nin;
    }

    public function sqlOperator(): string
    {
        return match ($this) {
            self::Eq => '=',
            self::Neq => '!=',
            self::Gt => '>',
            self::Gte => '>=',
            self::Lt => '<',
            self::Lte => '<=',
            self::Like => 'like',
            self::In, self::Nin, self::Null => throw new LogicException("Operator [{$this->value}] has no single SQL operator."),
        };
    }

    /**
     * @return list<self>
     */
    public static function comparison(): array
    {
        return [self::Eq, self::Neq, self::Gt, self::Gte, self::Lt, self::Lte, self::In, self::Nin, self::Null];
    }

    /**
     * @return list<self>
     */
    public static function equality(): array
    {
        return [self::Eq, self::Neq, self::In, self::Nin, self::Null];
    }
}
