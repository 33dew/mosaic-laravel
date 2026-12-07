<?php

namespace Mosaic\Fields\Concerns;

use LogicException;
use Mosaic\Resource;

trait ResolvesRelatedResource
{
    private ?Resource $resolvedRelatedResource = null;

    public function relatedResource(): Resource
    {
        if ($this->resolvedRelatedResource !== null) {
            return $this->resolvedRelatedResource;
        }

        $resource = app()->make($this->resource);

        if (! $resource instanceof Resource) {
            throw new LogicException("[{$this->resource}] is not a Mosaic resource.");
        }

        return $this->resolvedRelatedResource = $resource;
    }
}
