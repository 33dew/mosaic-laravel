<?php

namespace Mosaic\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Mosaic\Schema\OpenApiGenerator;
use Mosaic\Schema\SchemaBuilder;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'mosaic:openapi')]
final class OpenApiCommand extends Command
{
    protected $signature = 'mosaic:openapi
        {--output= : Write the specification to this file instead of stdout}
        {--server= : Server URL, defaults to APP_URL with the Mosaic prefix}';

    protected $description = 'Generate the OpenAPI 3.1 specification of the Mosaic API';

    public function handle(SchemaBuilder $schema, OpenApiGenerator $generator, Filesystem $files): int
    {
        $server = $this->option('server');

        return JsonOutput::write($this, $files, $generator->generate(
            $schema->definition(),
            is_string($server) && $server !== '' ? $server : rtrim(config()->string('app.url'), '/').'/'.config()->string('mosaic.prefix'),
        ));
    }
}
