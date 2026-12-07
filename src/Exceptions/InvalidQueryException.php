<?php

namespace Mosaic\Exceptions;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class InvalidQueryException extends HttpException
{
    /**
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct(400, __('mosaic::messages.invalid_query'));
    }

    public static function single(string $key, string $message): self
    {
        return new self([$key => [$message]]);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'errors' => $this->errors], 400);
    }
}
