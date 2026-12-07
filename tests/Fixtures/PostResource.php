<?php

namespace Mosaic\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Mosaic\Fields\BelongsTo;
use Mosaic\Fields\BelongsToMany;
use Mosaic\Fields\Boolean;
use Mosaic\Fields\Date;
use Mosaic\Fields\DateTime;
use Mosaic\Fields\Enum;
use Mosaic\Fields\File;
use Mosaic\Fields\HasMany;
use Mosaic\Fields\Id;
use Mosaic\Fields\Image;
use Mosaic\Fields\Markdown;
use Mosaic\Fields\Money;
use Mosaic\Fields\MorphMany;
use Mosaic\Fields\Number;
use Mosaic\Fields\Text;
use Mosaic\Fields\Textarea;
use Mosaic\Metrics\Partition;
use Mosaic\Metrics\Trend;
use Mosaic\Metrics\Value;
use Mosaic\Resource;
use Mosaic\Tests\Fixtures\Actions\ArchivePosts;
use Mosaic\Tests\Fixtures\Actions\DownloadPost;
use Mosaic\Tests\Fixtures\Actions\FeaturePost;
use Mosaic\Tests\Fixtures\Actions\PublishPosts;

final class PostResource extends Resource
{
    public static string $model = Post::class;

    public static string $title = 'title';

    public function fields(): array
    {
        return [
            Id::make()->filterable(),
            Text::make('title')->required()->max(200)->searchable()->sortable()->filterable(),
            Textarea::make('excerpt')->nullable()->hideFromIndex()->searchable(),
            Markdown::make('body')->nullable()->hideFromIndex(),
            Enum::make('status', PostStatus::class)->required()->filterable()->default(PostStatus::Draft->value),
            Number::make('views')->integer()->min(0)->sortable()->filterable()->default(0),
            Number::make('rating')->nullable()->min(0)->max(10)->filterable(),
            Money::make('price')->currency('EUR')->nullable()->min(0)->sortable()->filterable(),
            Boolean::make('is_featured')->filterable()->default(false),
            Date::make('publish_on')->nullable()->sortable()->filterable(),
            DateTime::make('published_at')->nullable()->sortable()->filterable(),
            BelongsTo::make('author', UserResource::class)->required()->filterable()->searchable(),
            Text::make('internal_note')->nullable()->filterable()->sortable()->canSee(fn (Request $request): bool => (bool) $request->user()?->getAttribute('is_admin')),
            Image::make('cover_path', 'Cover')->directory('covers')->nullable()->maxSize(1024)->filterable(),
            File::make('attachment_path', 'Attachment')->disk('local')->temporaryUrl(10)->acceptedTypes('pdf', 'txt')->nullable()->hideFromIndex(),
            BelongsToMany::make('tags', TagResource::class)->filterable()->pivotFields([
                Number::make('position')->integer()->nullable()->min(1),
                Boolean::make('featured'),
            ]),
            HasMany::make('comments', CommentResource::class)->filterable(),
            MorphMany::make('reactions', ReactionResource::class),
        ];
    }

    public function metrics(): array
    {
        return [
            Value::make('total-views')->sum('views')->onDashboard(),
            Value::make('new-posts')->count()->dateColumn('created_at')->ranges([7, 30])->onDashboard(),
            Value::make('average-rating')->average('rating')->format('number')->suffix(' / 10'),
            Trend::make('posts-per-day')->count()->dateColumn('created_at')->ranges([7]),
            Partition::make('posts-by-status')->count()->groupBy('status'),
            Value::make('featured')->count()->query(fn (Builder $query): Builder => $query->where('is_featured', true)),
            Value::make('admin-only')->count()->canSee(fn (Request $request): bool => (bool) $request->user()?->getAttribute('is_admin')),
        ];
    }

    public function actions(): array
    {
        return [
            PublishPosts::make()->bulk(),
            FeaturePost::make(),
            ArchivePosts::make()->onlyBulk()->confirm('Archive the selected posts?')->canRun(fn (Request $request): bool => (bool) $request->user()?->getAttribute('is_admin')),
            DownloadPost::make()->canSee(fn (Request $request): bool => $request->user() !== null),
        ];
    }

    public function query(Builder $query, Request $request): Builder
    {
        return $query->where('status', '!=', PostStatus::Archived->value);
    }
}
