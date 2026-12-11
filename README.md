# scalpels/graft

The Laravel side of Graft: serve a few routes, jobs and commands of your Laravel app from Go ([graft-go](https://github.com/scalpels-app/graft-go)) or Rust, and keep working in PHP exactly as you do today.

```sh
composer require scalpels/graft
```

Then mark what the Go or Rust app now serves:

```php
use Scalpels\Graft\Ported;

#[Ported(to: 'go', at: 'jobs/send_invoice.go')]
class SendInvoice implements ShouldQueue { ... }

class PostController
{
    #[Ported(to: 'go', at: 'handlers/posts/posts.go')]
    public function store(Request $request) { ... }
}
```

## Nothing changes until the app runs inside Go or Rust

On its own (Herd, Sail, `composer run dev`, your tests) the package does nothing: ported code still runs in PHP, so your app stays complete. Inside the Go or Rust binary, which sets `GRAFT_RUNTIME`, it:

- sends jobs marked `#[Ported]` to the Go or Rust worker's queue (`GRAFT_QUEUE`, default `go`), in place of hand-written `Queue::route` lines;
- skips commands marked `#[Ported]` in PHP's schedule, because the Go or Rust scheduler runs them;
- logs a warning when a ported controller action, job or command runs in PHP anyway, which usually means a Go route is missing. Methods other PHP code calls directly aren't caught;
- closes Octane workers' Redis connections after each request, because managed Redis such as Laravel Cloud's Valkey drops idle ones.

## Commands

- `php artisan graft:status` lists everything marked `#[Ported]` and what serves it.
- `php artisan graft:cache` caches that list; `php artisan optimize` runs it.

The Go or Rust app's `graft:check` reads the same list. It fails when a ported method changed in PHP after it was ported, because that change would never run in production.

## Deploying on every push

Copy [`stubs/graft.yml`](stubs/graft.yml) to `.github/workflows/graft.yml`. On every push to `main` it moves the commit in the Go or Rust app's `graft.lock`, and that app's CI checks the pair and deploys it. It needs a repository variable `GRAFT_APPS` (such as `acme/shop-go`, or several separated by spaces) and a secret `GRAFT_TOKEN` with Contents write on those repos only.

When both a Go and a Rust app serve the same PHP app, list each one that took a piece over: `#[Ported(to: ['go', 'rust'])]`. Each app acts only on the code ported to it.
