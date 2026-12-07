<?php

namespace Mosaic\Actions;

final readonly class ActionResponse
{
    private function __construct(
        public string $type,
        public ?string $message = null,
        public ?string $url = null,
        public ?string $filename = null,
    ) {}

    public static function message(string $message): self
    {
        return new self('message', message: $message);
    }

    public static function danger(string $message): self
    {
        return new self('danger', message: $message);
    }

    public static function redirect(string $url): self
    {
        return new self('redirect', url: $url);
    }

    public static function download(string $url, string $filename): self
    {
        return new self('download', url: $url, filename: $filename);
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return array_filter([
            'type' => $this->type,
            'message' => $this->message,
            'url' => $this->url,
            'filename' => $this->filename,
        ], fn (?string $value): bool => $value !== null);
    }
}
