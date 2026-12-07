<?php

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Mosaic\Schema\RuleDescriber;
use Mosaic\Tests\Fixtures\PostStatus;

it('describes rules without revealing tables and columns', function (): void {
    expect(RuleDescriber::describe([
        'required|string',
        'max:200',
        'unique:posts,slug',
        'exists:users,id',
        Rule::unique('posts', 'slug'),
        Rule::exists('users', 'id'),
        Rule::enum(PostStatus::class),
        Rule::in(['a', 'b']),
        Password::min(8),
        fn (string $attribute, mixed $value, Closure $fail): null => null,
        'string',
    ]))->toBe(['required', 'string', 'max:200', 'unique', 'exists', 'enum', 'in:"a","b"']);
});
