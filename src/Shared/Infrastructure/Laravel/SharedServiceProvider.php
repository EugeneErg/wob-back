<?php

declare(strict_types=1);

namespace Wob\Shared\Infrastructure\Laravel;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Wob\Shared\Domain\Clock;
use Wob\Shared\Domain\DomainEventBus;
use Wob\Shared\Infrastructure\SystemClock;

final class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // PSR-18 and PSR-17, bound to Guzzle.
        //
        // Shared rather than owned by whichever context happened to need them
        // first. They lived in Identity while only Google sign-in made outbound
        // calls; the moment run verification started making them too, the
        // binding depended on provider registration order — and Publishing,
        // registered later, found nothing there.
        $this->app->singleton(\Psr\Http\Client\ClientInterface::class, static fn (): \GuzzleHttp\Client => new \GuzzleHttp\Client([
            // Nothing outbound may hang a request or a queue worker.
            'timeout' => 15,
            'connect_timeout' => 3,
        ]));

        $this->app->singleton(
            \Psr\Http\Message\RequestFactoryInterface::class,
            static fn (): \GuzzleHttp\Psr7\HttpFactory => new \GuzzleHttp\Psr7\HttpFactory(),
        );

        $this->app->singleton(
            \Psr\Http\Message\StreamFactoryInterface::class,
            static fn (): \GuzzleHttp\Psr7\HttpFactory => new \GuzzleHttp\Psr7\HttpFactory(),
        );

        $this->app->singleton(Clock::class, SystemClock::class);
        $this->app->singleton(DomainEventBus::class, LaravelDomainEventBus::class);
    }

    /**
     * How often one visitor may ask, per minute.
     *
     * Not a quota on people — each number is well above what a hand can do —
     * but a stop for a script: signing in checks a signature, a run is replayed
     * by a single worker, and an upload takes disk.
     */
    public function boot(): void
    {
        foreach (['sign-in' => 20, 'upload' => 120, 'import' => 20, 'run' => 60] as $name => $perMinute) {
            RateLimiter::for($name, static fn (Request $request): Limit => Limit::perMinute($perMinute)
                ->by($name . ':' . (auth()->guard('web')->id() ?? $request->ip())));
        }
    }
}
