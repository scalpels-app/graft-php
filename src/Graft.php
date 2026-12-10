<?php

namespace Scalpels\Graft;

/**
 * What the Go or Rust app tells the PHP app about how it runs it.
 *
 * Everything here is read from the process environment rather than config,
 * so it works when the config is cached, and it is absent when the PHP app
 * runs on its own: then Graft does nothing.
 */
final class Graft
{
    /**
     * The app the PHP app is running inside ("go" or "rust"), or null when
     * it runs on its own, as in local development.
     */
    public static function runtime(): ?string
    {
        return self::env('GRAFT_RUNTIME');
    }

    public static function active(): bool
    {
        return self::runtime() !== null;
    }

    /**
     * The queue that the Go or Rust worker takes, where ported jobs go.
     */
    public static function queue(): string
    {
        return self::env('GRAFT_QUEUE') ?? self::runtime() ?? 'go';
    }

    private static function env(string $name): ?string
    {
        $value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
