<?php

namespace Mosaic\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

final class Team extends Model
{
    protected $guarded = [];

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
