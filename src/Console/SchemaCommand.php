<?php

namespace Mosaic\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Mosaic\Schema\SchemaBuilder;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand(name: 'mosaic:schema')]
final class SchemaCommand extends Command
{
    protected $signature = 'mosaic:schema {--output= : Write the schema to this file instead of stdout}';

    protected $description = 'Export the full Mosaic schema (every resource and field) as JSON for the TypeScript generator';

    public function handle(SchemaBuilder $schema, Filesystem $files): int
    {
        return JsonOutput::write($this, $files, SchemaBuilder::toArray($schema->definition()));
    }
}
