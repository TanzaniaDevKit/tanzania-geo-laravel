<?php

declare(strict_types=1);

namespace TanzaniaDevKit\LaravelGeo\Tests\Fixtures;

use Illuminate\Contracts\Debug\ExceptionHandler;

/**
 * An exception handler that remembers what was reported to it.
 */
final class RecordingHandler implements ExceptionHandler
{
    /** @var list<\Throwable> */
    public array $reported = [];

    public function report(\Throwable $e): void
    {
        $this->reported[] = $e;
    }

    public function shouldReport(\Throwable $e): bool
    {
        return true;
    }

    public function render($request, \Throwable $e)
    {
        throw $e;
    }

    public function renderForConsole($output, \Throwable $e): void
    {
        throw $e;
    }
}
