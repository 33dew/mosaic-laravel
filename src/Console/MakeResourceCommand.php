<?php

namespace Mosaic\Console;

use Illuminate\Console\GeneratorCommand;
use Illuminate\Support\Str;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'make:mosaic-resource')]
final class MakeResourceCommand extends GeneratorCommand
{
    protected $name = 'make:mosaic-resource';

    protected $description = 'Create a new Mosaic resource class';

    protected $type = 'Resource';

    protected function getStub(): string
    {
        $custom = $this->laravel->basePath('stubs/mosaic-resource.stub');

        return file_exists($custom) ? $custom : __DIR__.'/../../stubs/resource.stub';
    }

    protected function getDefaultNamespace($rootNamespace): string
    {
        return $rootNamespace.'\\Mosaic';
    }

    protected function getNameInput(): string
    {
        $name = trim(parent::getNameInput());

        return Str::endsWith($name, 'Resource') ? $name : $name.'Resource';
    }

    protected function buildClass($name): string
    {
        $option = $this->option('model');
        $model = is_string($option) && $option !== ''
            ? $option
            : Str::beforeLast(class_basename($name), 'Resource');
        $namespacedModel = str_contains($model, '\\') ? ltrim($model, '\\') : $this->qualifyModel($model);

        return str_replace(
            ['{{ namespacedModel }}', '{{ model }}'],
            [$namespacedModel, class_basename($namespacedModel)],
            parent::buildClass($name),
        );
    }

    /**
     * @return list<array{0: string, 1: string|null, 2: int, 3: string}>
     */
    protected function getOptions(): array
    {
        return [
            ['model', 'm', InputOption::VALUE_REQUIRED, 'The model the resource describes'],
            ['force', 'f', InputOption::VALUE_NONE, 'Create the class even if the resource already exists'],
        ];
    }
}
