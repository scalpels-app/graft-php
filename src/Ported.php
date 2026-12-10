<?php

namespace Scalpels\Graft;

use Attribute;

/**
 * Marks PHP code that the Go or Rust app now serves in production.
 *
 * Put it on a job, a command, a controller, or a controller action:
 *
 *     #[Ported(to: 'go', at: 'handlers/guestbook.go')]
 *     public function store(Request $request) { ... }
 *
 * The code keeps working in PHP, so local development and tests don't
 * change. Inside the Go or Rust app, Graft sends ported jobs to that app's
 * queue, takes ported commands off PHP's schedule, and logs a warning when
 * ported code runs in PHP anyway.
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
final class Ported
{
    /**
     * @param  string  $to  The app that serves it now: "go" or "rust".
     * @param  string|null  $at  Where the replacement lives in that app, such as a file path.
     */
    public function __construct(
        public string $to = 'go',
        public ?string $at = null,
    ) {}
}
