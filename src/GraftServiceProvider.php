<?php

namespace Scalpels\Graft;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

class GraftServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Manifest::class, fn ($app) => Manifest::load($app));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([Console\StatusCommand::class, Console\CacheCommand::class, Console\ClearCommand::class, Console\ManifestCommand::class]);
            $this->optimizes(optimize: 'graft:cache', clear: 'graft:clear', key: 'graft');
        }

        // On its own, as in local development and tests, the app runs
        // exactly as it did before Graft: ported code still runs in PHP.
        if (! Graft::active()) {
            return;
        }

        $this->app->booted(function () {
            // Only what this app took over: a job ported to Rust alone
            // still runs on PHP's queue inside the Go app.
            $manifest = $this->app->make(Manifest::class)->for(Graft::runtime());

            // Ported jobs go to the queue the Go or Rust worker takes.
            if ($jobs = $manifest->jobClasses()) {
                Queue::route(array_fill_keys($jobs, Graft::queue()));
            }

            $this->skipPortedScheduledCommands($manifest);
            $this->warnWhenPortedCodeRuns($manifest);
            $this->disconnectOctaneFromRedis();
        });
    }

    /**
     * The Go or Rust scheduler runs ported commands itself, so PHP's
     * schedule skips them. The schedule is complete once the console
     * kernel has loaded routes/console.php, which is before any command
     * starts.
     */
    private function skipPortedScheduledCommands(Manifest $manifest): void
    {
        $ported = $manifest->commandNames();
        if (! $ported) {
            return;
        }

        Event::listen(CommandStarting::class, function (CommandStarting $event) use ($ported) {
            if (! str_starts_with((string) $event->command, 'schedule:')) {
                return;
            }
            foreach ($this->app->make(Schedule::class)->events() as $scheduled) {
                $name = self::scheduledCommandName((string) $scheduled->command);
                if ($name !== null && in_array($name, $ported, true)) {
                    $scheduled->skip(fn () => true);
                    $scheduled->description ??= $name.' (ported to '.Graft::runtime().')';
                }
            }
        });
    }

    /**
     * The artisan command an event runs, such as guestbook:thank for
     * "'/usr/bin/php' 'artisan' guestbook:thank --force".
     */
    public static function scheduledCommandName(string $command): ?string
    {
        return preg_match("/(?:^|\\s)'?artisan'?(?:\\s+'?--?[^\\s']*'?)*\\s+'?([^\\s'-][^\\s']*)/", $command, $match) ? $match[1] : null;
    }

    /**
     * Ported entry points shouldn't run in PHP any more. When one does, a
     * Go or Rust route is usually missing, so say which.
     */
    private function warnWhenPortedCodeRuns(Manifest $manifest): void
    {
        Event::listen(RouteMatched::class, function (RouteMatched $event) use ($manifest) {
            [$class, $method] = array_pad(explode('@', $event->route->getActionName()), 2, '__invoke');
            if ($entry = $manifest->forAction($class, $method)) {
                Log::warning('Graft: ported code ran in PHP', [
                    'route' => $event->request->method().' /'.ltrim($event->route->uri(), '/'),
                    'action' => $class.'@'.$method,
                    'ported_to' => Graft::runtime(),
                    'at' => $entry['at'] ?? null,
                ]);
            }
        });

        if ($jobs = $manifest->jobClasses()) {
            Event::listen(JobProcessing::class, function (JobProcessing $event) use ($jobs) {
                if (in_array($event->job->resolveName(), $jobs, true)) {
                    Log::warning('Graft: ported job ran in PHP', ['job' => $event->job->resolveName(), 'queue' => $event->job->getQueue()]);
                }
            });
        }

        if ($commands = $manifest->commandNames()) {
            Event::listen(CommandStarting::class, function (CommandStarting $event) use ($commands) {
                if (in_array($event->command, $commands, true)) {
                    Log::warning('Graft: ported command ran in PHP', ['command' => $event->command]);
                }
            });
        }
    }

    /**
     * Managed Redis, such as Laravel Cloud's Valkey, drops idle connections,
     * and an Octane worker would otherwise fail its next request on the
     * stale one. Octane's DisconnectFromDatabases does the same for SQL.
     */
    private function disconnectOctaneFromRedis(): void
    {
        if (interface_exists(\Laravel\Octane\Contracts\OperationTerminated::class)) {
            Event::listen(\Laravel\Octane\Contracts\OperationTerminated::class, Listeners\DisconnectFromRedis::class);
        }
    }
}
