<?php

namespace Scalpels\Graft;

use Illuminate\Console\Command;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Routing\Router;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Finder\Finder;

/**
 * Everything in the app marked #[Ported].
 *
 * Each entry is an array with:
 *   - kind: "job", "command", "controller" (a class) or "action" (a method)
 *   - class, and method for an action
 *   - name: the command's name, for commands
 *   - routes: "METHOD /uri" for controllers and actions
 *   - to: the apps that serve it now, as a list; at: from the attribute
 *   - file, lines: where the marked code is, relative to the app
 *   - hash: sha256 of the marked code (the class or the method), so the Go
 *     or Rust app can tell when ported code changed in PHP after the port
 *
 * `php artisan graft:cache` (part of `optimize`) stores it in
 * bootstrap/cache/graft.php, so the app doesn't scan for it on every boot.
 */
final class Manifest
{
    /** @param  list<array<string, mixed>>  $entries */
    public function __construct(public readonly array $entries) {}

    public static function cachePath(Application $app): string
    {
        return $app->bootstrapPath('cache/graft.php');
    }

    public static function load(Application $app): self
    {
        $path = self::cachePath($app);

        return is_file($path) ? new self(require $path) : self::discover($app);
    }

    public static function discover(Application $app): self
    {
        $entries = [];
        foreach (self::markedClasses($app->path()) as $class) {
            array_push($entries, ...self::entriesFor($app, new ReflectionClass($class)));
        }
        usort($entries, fn ($a, $b) => [$a['kind'], $a['class'], $a['method'] ?? ''] <=> [$b['kind'], $b['class'], $b['method'] ?? '']);

        return new self($entries);
    }

    /** @return list<array<string, mixed>> */
    public function ofKind(string $kind): array
    {
        return array_values(array_filter($this->entries, fn ($e) => $e['kind'] === $kind));
    }

    /**
     * Only the entries ported to $runtime, such as "go".
     */
    public function for(string $runtime): self
    {
        return new self(array_values(array_filter($this->entries, fn ($e) => in_array($runtime, (array) $e['to'], true))));
    }

    /** @return list<string> */
    public function jobClasses(): array
    {
        return array_column($this->ofKind('job'), 'class');
    }

    /** @return list<string> */
    public function commandNames(): array
    {
        return array_column($this->ofKind('command'), 'name');
    }

    /**
     * The entry for a controller action, if it or its controller is ported.
     */
    public function forAction(string $class, string $method): ?array
    {
        foreach ($this->entries as $entry) {
            if ($entry['class'] === $class && ($entry['kind'] === 'controller' || ($entry['method'] ?? null) === $method)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Classes under $path whose file mentions Ported. Reading files is far
     * cheaper than loading every class to look at its attributes.
     *
     * @return list<class-string>
     */
    private static function markedClasses(string $path): array
    {
        if (! is_dir($path)) {
            return [];
        }

        $classes = [];
        foreach ((new Finder)->files()->in($path)->name('*.php')->contains('Ported') as $file) {
            $source = $file->getContents();
            if (preg_match('/^namespace\s+([^;\s]+)\s*;/m', $source, $namespace)
                && preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*class\s+(\w+)/m', $source, $class)) {
                $name = $namespace[1].'\\'.$class[1];
                if (class_exists($name)) {
                    $classes[] = $name;
                }
            }
        }

        return $classes;
    }

    /** @return list<array<string, mixed>> */
    private static function entriesFor(Application $app, ReflectionClass $class): array
    {
        $entries = [];

        if ($ported = self::attribute($class)) {
            $kind = match (true) {
                $class->implementsInterface(ShouldQueue::class) => 'job',
                $class->isSubclassOf(Command::class) => 'command',
                default => 'controller',
            };
            $entries[] = array_filter([
                'kind' => $kind,
                'class' => $class->getName(),
                'name' => $kind === 'command' ? $app->make($class->getName())->getName() : null,
                'routes' => $kind === 'controller' ? self::routes($app, $class->getName()) : null,
                ...self::marked($app, $class, $class, $ported),
            ], fn ($value) => $value !== null);
        }

        foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->getDeclaringClass()->getName() === $class->getName() && ($ported = self::attribute($method))) {
                $entries[] = [
                    'kind' => 'action',
                    'class' => $class->getName(),
                    'method' => $method->getName(),
                    'routes' => self::routes($app, $class->getName(), $method->getName()),
                    ...self::marked($app, $class, $method, $ported),
                ];
            }
        }

        return $entries;
    }

    private static function attribute(ReflectionClass|ReflectionMethod $target): ?Ported
    {
        return ($target->getAttributes(Ported::class)[0] ?? null)?->newInstance();
    }

    private static function marked(Application $app, ReflectionClass $class, ReflectionClass|ReflectionMethod $target, Ported $ported): array
    {
        $file = $class->getFileName();
        $start = $target->getStartLine();
        $end = $target->getEndLine();
        $lines = array_slice(file($file), $start - 1, $end - $start + 1);

        return [
            'to' => array_values((array) $ported->to),
            'at' => $ported->at,
            'file' => ltrim(str_replace('\\', '/', substr($file, strlen($app->basePath()))), '/'),
            'lines' => $start.'-'.$end,
            'hash' => hash('sha256', str_replace("\r\n", "\n", implode('', $lines))),
        ];
    }

    /** @return list<string> */
    private static function routes(Application $app, string $class, ?string $method = null): array
    {
        $routes = [];
        foreach ($app->make(Router::class)->getRoutes() as $route) {
            [$controller, $action] = array_pad(explode('@', $route->getActionName()), 2, null);
            if ($controller === $class && ($method === null || $action === $method)) {
                foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                    $routes[] = $verb.' /'.ltrim($route->uri(), '/');
                }
            }
        }

        return $routes;
    }
}
