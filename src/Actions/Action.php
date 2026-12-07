<?php

namespace Mosaic\Actions;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Fluent;
use Illuminate\Support\Str;
use Mosaic\Authorization\Authorizer;
use Mosaic\Fields\Field;

/**
 * @template TModel of Model = Model
 */
abstract class Action
{
    protected bool $bulk = false;

    protected bool $single = true;

    protected ?string $confirmation = null;

    /** @var (Closure(Request, TModel): bool)|null */
    protected ?Closure $runCallback = null;

    /** @var (Closure(Request): bool)|null */
    protected ?Closure $seeCallback = null;

    final public function __construct() {}

    public static function make(): static
    {
        return new static; // @phpstan-ignore return.type (new static cannot infer the TModel bound by the subclass, the subclass @extends tag defines it)
    }

    /**
     * @param  Fluent<string, mixed>  $fields
     * @param  Collection<int, TModel>  $models
     */
    abstract public function handle(Fluent $fields, Collection $models): ?ActionResponse;

    /**
     * @return list<Field>
     */
    public function fields(): array
    {
        return [];
    }

    public function uriKey(): string
    {
        return Str::kebab(class_basename(static::class));
    }

    public function name(): string
    {
        return Str::of(class_basename(static::class))->snake(' ')->ucfirst()->toString();
    }

    public function bulk(bool $bulk = true): static
    {
        $this->bulk = $bulk;

        return $this;
    }

    public function onlyBulk(): static
    {
        $this->bulk = true;
        $this->single = false;

        return $this;
    }

    public function isBulk(): bool
    {
        return $this->bulk;
    }

    public function isSingle(): bool
    {
        return $this->single;
    }

    public function confirm(string $message): static
    {
        $this->confirmation = $message;

        return $this;
    }

    public function confirmation(): ?string
    {
        return $this->confirmation;
    }

    /**
     * @param  Closure(Request, TModel): bool  $callback
     */
    public function canRun(Closure $callback): static
    {
        $this->runCallback = $callback;

        return $this;
    }

    /**
     * @param  Closure(Request): bool  $callback
     */
    public function canSee(Closure $callback): static
    {
        $this->seeCallback = $callback;

        return $this;
    }

    public function hasVisibilityCallback(): bool
    {
        return $this->seeCallback !== null;
    }

    public function isVisible(Request $request): bool
    {
        return $this->seeCallback === null || ($this->seeCallback)($request);
    }

    public function authorizedToRun(Request $request, Model $model, Authorizer $authorizer): bool
    {
        return $this->runCallback === null
            ? $authorizer->allows($request, 'update', $model)
            : ($this->runCallback)($request, $model); // @phpstan-ignore argument.type (records are loaded through the owning resource query, so they are always TModel)
    }
}
