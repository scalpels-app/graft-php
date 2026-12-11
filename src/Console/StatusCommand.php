<?php

namespace Scalpels\Graft\Console;

use Illuminate\Console\Command;
use Scalpels\Graft\Graft;
use Scalpels\Graft\Manifest;

class StatusCommand extends Command
{
    protected $signature = 'graft:status';

    protected $description = 'List the code that Go or Rust serves in production';

    public function handle(): int
    {
        $entries = Manifest::discover($this->laravel)->entries;

        $this->components->twoColumnDetail('Running inside', Graft::runtime() ?? 'PHP only (ported code runs in PHP here)');

        if (! $entries) {
            $this->components->info('Nothing is marked #[Ported] yet.');

            return self::SUCCESS;
        }

        $this->table(['Kind', 'PHP', 'Serves', 'Ported to'], array_map(fn ($e) => [
            $e['kind'],
            $e['class'].(isset($e['method']) ? '@'.$e['method'] : ''),
            implode("\n", $e['routes'] ?? []) ?: ($e['name'] ?? ($e['kind'] === 'job' ? 'queue: '.Graft::queue() : '')),
            implode(', ', (array) $e['to']).(isset($e['at']) ? ': '.$e['at'] : ''),
        ], $entries));

        return self::SUCCESS;
    }
}
