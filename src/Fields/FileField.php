<?php

namespace Mosaic\Fields;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mosaic\Query\FilterOperator;
use RuntimeException;

abstract class FileField extends Field
{
    protected ?string $disk = null;

    protected string $directory = '';

    protected ?int $temporaryUrlMinutes = null;

    /** @var list<string> */
    private array $obsolete = [];

    /** @var list<string> */
    private array $uploaded = [];

    public function disk(string $disk): static
    {
        $this->disk = $disk;

        return $this;
    }

    public function directory(string $directory): static
    {
        $this->directory = trim($directory, '/');

        return $this;
    }

    public function acceptedTypes(string ...$extensions): static
    {
        return $this->rules('extensions:'.implode(',', $extensions), 'mimes:'.implode(',', $extensions));
    }

    public function maxSize(int $kilobytes): static
    {
        return $this->rules('max:'.$kilobytes);
    }

    public function temporaryUrl(int $minutes = 5): static
    {
        $this->temporaryUrlMinutes = $minutes;

        return $this;
    }

    public function diskName(): string
    {
        return $this->disk ?? config()->string('mosaic.files.disk', config()->string('filesystems.default'));
    }

    public function isSortable(): bool
    {
        return false;
    }

    public function isSearchable(): bool
    {
        return false;
    }

    public function filterOperators(): array
    {
        return [FilterOperator::Null];
    }

    public function resolve(Model $model): mixed
    {
        $path = $model->getAttribute($this->attribute);

        if (! is_string($path) || $path === '') {
            return null;
        }

        $url = $this->temporaryUrlMinutes === null
            ? $this->storage()->url($path)
            : Storage::disk($this->diskName())->temporaryUrl($path, now()->addMinutes($this->temporaryUrlMinutes));

        return ['path' => $path, 'url' => $url];
    }

    public function exportValue(Model $model): string
    {
        $path = $model->getAttribute($this->attribute);

        return is_string($path) ? $path : '';
    }

    public function fill(Model $model, mixed $value): void
    {
        if (! $value instanceof UploadedFile && $value !== null) {
            return;
        }

        $current = $model->getAttribute($this->attribute);

        if (is_string($current) && $current !== '') {
            $this->obsolete[] = $current;
        }

        if ($value === null) {
            $model->setAttribute($this->attribute, null);

            return;
        }

        $path = $value->store($this->directory, ['disk' => $this->diskName()]);

        if ($path === false) {
            throw new RuntimeException("The file for [{$this->attribute}] could not be stored.");
        }

        $this->uploaded[] = $path;
        $model->setAttribute($this->attribute, $path);
    }

    public function afterSave(Model $model): void
    {
        $this->storage()->delete($this->obsolete);
        $this->obsolete = [];
        $this->uploaded = [];
    }

    public function saveFailed(Model $model): void
    {
        $this->storage()->delete($this->uploaded);
        $this->obsolete = [];
        $this->uploaded = [];
    }

    public function afterDelete(Model $model): void
    {
        $path = $model->getAttribute($this->attribute);

        if (is_string($path) && $path !== '') {
            $this->storage()->delete($path);
        }
    }

    private function storage(): Filesystem
    {
        return Storage::disk($this->diskName());
    }
}
