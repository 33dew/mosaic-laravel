<?php

namespace Mosaic;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

final class ResourceRegistry
{
    /** @var array<string, class-string<Resource>> */
    private array $resources = [];

    /**
     * @param  iterable<class-string<Resource>>  $resources
     */
    public function __construct(
        private readonly Container $container,
        iterable $resources = [],
    ) {
        foreach ($resources as $resource) {
            $this->register($resource);
        }
    }

    /**
     * @param  class-string<Resource>  $resource
     */
    public function register(string $resource): void
    {
        if (! is_subclass_of($resource, Resource::class)) {
            throw new InvalidArgumentException("[{$resource}] must extend ".Resource::class.'.');
        }

        $uriKey = $resource::uriKey();

        if ($uriKey === 'mosaic') {
            throw new InvalidArgumentException("[{$resource}] uses the reserved uri key [mosaic].");
        }

        if (isset($this->resources[$uriKey]) && $this->resources[$uriKey] !== $resource) {
            throw new InvalidArgumentException("[{$resource}] and [{$this->resources[$uriKey]}] share the uri key [{$uriKey}].");
        }

        $this->resources[$uriKey] = $resource;
    }

    public function discover(string $directory, string $namespace): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        $paths = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $paths[] = $file->getPathname();
            }
        }

        sort($paths, SORT_STRING);

        foreach ($paths as $path) {
            $relative = substr($path, strlen($directory) + 1, -4);
            $class = rtrim($namespace, '\\').'\\'.str_replace(DIRECTORY_SEPARATOR, '\\', $relative);

            if (class_exists($class) && is_subclass_of($class, Resource::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $this->register($class);
            }
        }
    }

    /**
     * @return array<string, class-string<Resource>>
     */
    public function all(): array
    {
        return $this->resources;
    }

    /**
     * @return class-string<Resource>|null
     */
    public function find(string $uriKey): ?string
    {
        return $this->resources[$uriKey] ?? null;
    }

    public function resolve(string $uriKey): ?Resource
    {
        $class = $this->find($uriKey);

        if ($class === null) {
            return null;
        }

        $resource = $this->container->make($class);

        return $resource instanceof Resource ? $resource : null;
    }
}
