<?php

namespace Scalpels\Graft\Console;

use Illuminate\Console\Command;
use Scalpels\Graft\Manifest;

class CacheCommand extends Command
{
    protected $signature = 'graft:cache';

    protected $description = 'Cache the list of code marked #[Ported]';

    public function handle(): int
    {
        $this->callSilently('graft:clear');
        $path = Manifest::cachePath($this->laravel);
        file_put_contents($path, '<?php return '.var_export(Manifest::discover($this->laravel)->entries, true).';'.PHP_EOL);
        $this->components->info('Graft manifest cached.');

        return self::SUCCESS;
    }
}
