<?php

use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Enum as EnumRule;
use Illuminate\Validation\Rules\Unique;
use Mosaic\Context;
use Mosaic\Fields\BelongsTo;
use Mosaic\Fields\Boolean;
use Mosaic\Fields\Date;
use Mosaic\Fields\DateTime;
use Mosaic\Fields\Email;
use Mosaic\Fields\Enum;
use Mosaic\Fields\Id;
use Mosaic\Fields\Markdown;
use Mosaic\Fields\Number;
use Mosaic\Fields\Password;
use Mosaic\Fields\Text;
use Mosaic\Fields\Textarea;
use Mosaic\Tests\Fixtures\Post;
use Mosaic\Tests\Fixtures\PostStatus;
use Mosaic\Tests\Fixtures\User;
use Mosaic\Tests\Fixtures\UserResource;
use Mosaic\Validation\ExistsInResource;

it('derives labels from attributes', function (): void {
    expect(Text::make('published_at')->label())->toBe('Published at')
        ->and(Text::make('title', 'Headline')->label())->toBe('Headline')
        ->and(Id::make()->label())->toBe('ID');
});

it('reports field types', function (): void {
    expect([
        Id::make()->type(),
        Text::make('a')->type(),
        Textarea::make('a')->type(),
        Markdown::make('a')->type(),
        Email::make('a')->type(),
        Password::make('a')->type(),
        Number::make('a')->type(),
        Number::make('a')->integer()->type(),
        Boolean::make('a')->type(),
        Date::make('a')->type(),
        DateTime::make('a')->type(),
        Enum::make('a', PostStatus::class)->type(),
        BelongsTo::make('author', UserResource::class)->type(),
    ])->toBe(['id', 'text', 'textarea', 'markdown', 'email', 'password', 'number', 'integer', 'boolean', 'date', 'datetime', 'enum', 'belongsTo']);
});

it('builds creation and update rules', function (): void {
    $model = new Post;

    expect(Text::make('title')->required()->max(200)->rulesForCreation($model))->toBe(['required', 'string', 'max:200'])
        ->and(Text::make('title')->required()->rulesForUpdate($model))->toBe(['sometimes', 'required', 'string'])
        ->and(Text::make('title')->nullable()->rulesForCreation($model))->toBe(['nullable', 'string'])
        ->and(Text::make('title')->nullable()->rulesForUpdate($model))->toBe(['sometimes', 'nullable', 'string'])
        ->and(Text::make('title')->rulesForCreation($model))->toBe(['sometimes', 'string'])
        ->and(Number::make('views')->integer()->rulesForCreation($model))->toBe(['sometimes', 'integer'])
        ->and(Boolean::make('flag')->rulesForCreation($model))->toBe(['sometimes', 'boolean'])
        ->and(Email::make('email')->rulesForCreation($model))->toBe(['sometimes', 'string', 'email'])
        ->and(Date::make('day')->rulesForCreation($model))->toBe(['sometimes', 'date_format:Y-m-d'])
        ->and(DateTime::make('at')->rulesForCreation($model))->toBe(['sometimes', 'date'])
        ->and(Text::make('code')->creationRules('required')->rulesForCreation($model))->toBe(['string', 'required'])
        ->and(Text::make('code')->creationRules('alpha')->updateRules('alpha_num')->rulesForCreation($model))->toBe(['sometimes', 'string', 'alpha'])
        ->and(Text::make('code')->creationRules('alpha')->updateRules('alpha_num')->rulesForUpdate($model))->toBe(['sometimes', 'string', 'alpha_num']);

    expect(Enum::make('status', PostStatus::class)->rulesForCreation($model)[1])->toBeInstanceOf(EnumRule::class)
        ->and(BelongsTo::make('author', UserResource::class)->rulesForCreation($model)[1])->toBeInstanceOf(ExistsInResource::class)
        ->and(Email::make('email')->unique()->rulesForUpdate(new User)[3])->toBeInstanceOf(Unique::class);
});

it('controls visibility per context', function (): void {
    $field = Text::make('body')->hideFromIndex();

    expect($field->isShownOn(Context::Index))->toBeFalse()
        ->and($field->isShownOn(Context::Detail))->toBeTrue()
        ->and(Id::make()->isShownOn(Context::Creation))->toBeFalse()
        ->and(Password::make('password')->isShownOn(Context::Detail))->toBeFalse()
        ->and(Password::make('password')->isShownOn(Context::Update))->toBeTrue()
        ->and(Text::make('a')->onlyOnForms()->isShownOn(Context::Index))->toBeFalse()
        ->and(Text::make('a')->exceptOnForms()->isShownOn(Context::Update))->toBeFalse();
});

it('evaluates readonly and visibility callbacks', function (): void {
    $request = Request::create('/');
    $field = Text::make('a')
        ->readonly(fn (Request $request, mixed $model): bool => $model === null)
        ->canSee(fn (): bool => false);

    expect($field->isReadonly($request))->toBeTrue()
        ->and($field->isReadonly($request, new Post))->toBeFalse()
        ->and($field->isVisible($request))->toBeFalse()
        ->and(Id::make()->isReadonly($request))->toBeTrue();
});

it('resolves default values lazily', function (): void {
    $request = Request::create('/?x=from-request');

    expect(Text::make('a')->default(fn (Request $request): mixed => $request->query('x'))->resolveDefault($request))->toBe('from-request')
        ->and(Text::make('a')->hasDefault())->toBeFalse();
});

it('rejects belongs to fields pointing at other relation types', function (): void {
    BelongsTo::make('getKey', UserResource::class)->relation(new Post);
})->throws(LogicException::class, 'must return a BelongsTo relation');

it('only allows declared filter operators', function (): void {
    expect(Text::make('a')->filterable()->isFilterable())->toBeTrue()
        ->and(Password::make('a')->filterable()->isFilterable())->toBeFalse()
        ->and(BelongsTo::make('author', UserResource::class)->sortable()->isSortable())->toBeFalse();
});
