<?php

namespace Mosaic\Query;

use Illuminate\Pagination\Cursor;
use Mosaic\Fields\BelongsTo;

final readonly class QueryParameters
{
    /**
     * @param  list<BelongsTo>  $includes
     * @param  array<string, list<string>>  $fields
     * @param  list<Sort>  $sorts
     * @param  list<Filter>  $filters
     */
    public function __construct(
        public array $includes = [],
        public array $fields = [],
        public array $sorts = [],
        public array $filters = [],
        public ?string $search = null,
        public int $pageSize = 25,
        public int $pageNumber = 1,
        public bool $cursorMode = false,
        public ?Cursor $cursor = null,
        public ?TrashedFilter $trashed = null,
        public bool $abilities = false,
    ) {}

    public function includes(BelongsTo $field): bool
    {
        foreach ($this->includes as $include) {
            if ($include->attribute === $field->attribute) {
                return true;
            }
        }

        return false;
    }

    public function wantsField(string $uriKey, string $attribute): bool
    {
        return ! isset($this->fields[$uriKey]) || in_array($attribute, $this->fields[$uriKey], true);
    }

    public function withoutIncludes(): self
    {
        return new self(fields: $this->fields);
    }
}
