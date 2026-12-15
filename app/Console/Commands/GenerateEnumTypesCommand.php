<?php

namespace App\Console\Commands;

use BackedEnum;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use ReflectionEnum;

/**
 * Writes a TypeScript type for each backed enum in app/Enums, so the pages name the same values
 * the server sends. With --check it changes nothing, and fails when the file is out of date.
 */
#[Signature('typescript:enums {--check : Fail instead of writing when the file is out of date}')]
#[Description('Generate TypeScript types from the PHP enums')]
class GenerateEnumTypesCommand extends Command
{
    public const string Path = 'resources/js/types/enums.ts';

    public function handle(): int
    {
        $path = base_path(self::Path);
        $types = $this->types();

        if (! $this->option('check')) {
            File::put($path, $types);
            $this->info('Wrote '.self::Path.'.');

            return self::SUCCESS;
        }

        if (! File::exists($path) || File::get($path) !== $types) {
            $this->error(self::Path.' is out of date. Run `php artisan typescript:enums`.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function types(): string
    {
        $types = collect(File::files(app_path('Enums')))
            ->map(fn ($file) => 'App\\Enums\\'.$file->getFilenameWithoutExtension())
            ->filter(fn (string $class) => is_subclass_of($class, BackedEnum::class))
            ->sort()
            ->map(fn (string $class) => $this->type($class));

        return "// Generated from app/Enums by `php artisan typescript:enums`. Edit the enums, not this file.\n\n"
            .$types->implode("\n\n")."\n";
    }

    /**
     * @param  class-string<BackedEnum>  $class
     */
    private function type(string $class): string
    {
        $values = array_map(
            fn (BackedEnum $case) => is_string($case->value) ? "'{$case->value}'" : (string) $case->value,
            $class::cases(),
        );

        return "// {$class}\nexport type ".(new ReflectionEnum($class))->getShortName().' = '.implode(' | ', $values).';';
    }
}
