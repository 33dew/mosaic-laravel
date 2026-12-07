<?php

namespace Mosaic\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Console\Output\OutputInterface;

final class JsonOutput
{
    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function write(Command $command, Filesystem $files, array $data): int
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
        $output = $command->option('output');

        if (! is_string($output) || $output === '') {
            $command->getOutput()->write($json, false, OutputInterface::OUTPUT_RAW);

            return Command::SUCCESS;
        }

        $files->ensureDirectoryExists(dirname($output));
        $files->put($output, $json);
        $command->info("Written to [{$output}].");

        return Command::SUCCESS;
    }
}
