<?php

namespace Mosaic\Tests\Fixtures\Actions;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Fluent;
use Mosaic\Actions\Action;
use Mosaic\Actions\ActionResponse;
use Mosaic\Fields\Number;
use Mosaic\Fields\Text;
use Mosaic\Tests\Fixtures\Post;

/**
 * @extends Action<Post>
 */
final class FeaturePost extends Action
{
    public function fields(): array
    {
        return [
            Text::make('note')->required()->max(50),
            Number::make('boost')->integer()->min(1),
        ];
    }

    /**
     * @param  Fluent<string, mixed>  $fields
     * @param  Collection<int, Post>  $models
     */
    public function handle(Fluent $fields, Collection $models): ?ActionResponse
    {
        foreach ($models as $model) {
            $model->update(['is_featured' => true, 'internal_note' => $fields->string('note')->toString(), 'views' => $fields->integer('boost')]);
        }

        return null;
    }
}
