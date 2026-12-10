<?php

namespace Scalpels\Graft\Console;

use Illuminate\Console\Command;
use Scalpels\Graft\Manifest;

class ClearCommand extends Command
{
    protected $signature = 'graft:clear';

    protected $description = 'Remove the cached list of code marked #[Ported]';

    public function handle(): int
    {
        @unlink(Manifest::cachePath($this->laravel));
        $this->components->info('Graft manifest cleared.');

        return self::SUCCESS;
    }
}
