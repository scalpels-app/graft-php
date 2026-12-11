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
 * When a Go app and a Rust app both serve the PHP app, list each one that
 * took the code over: #[Ported(to: ['go', 'rust'])]. Each app acts only on
 * the code ported to it.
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
     * @param  string|list<string>  $to  The app or apps that serve it now: "go", "rust", or both.
     * @param  string|null  $at  Where the replacement lives in that app, such as a file path.
     */
    public function __construct(
        public string|array $to = 'go',
        public ?string $at = null,
    ) {}
}
