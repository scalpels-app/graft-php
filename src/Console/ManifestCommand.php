<?php

namespace Scalpels\Graft\Console;

use Illuminate\Console\Command;
use Scalpels\Graft\Manifest;

/**
 * Prints the manifest as JSON. The Go and Rust apps' graft:check reads it.
 */
class ManifestCommand extends Command
{
    protected $signature = 'graft:manifest';

    protected $description = 'Print the code marked #[Ported] as JSON';

    protected $hidden = true;

    public function handle(): int
    {
        $this->line(json_encode(Manifest::discover($this->laravel)->entries, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return self::SUCCESS;
    }
}
