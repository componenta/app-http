<?php

declare(strict_types=1);

namespace Componenta\App\Server;

use Componenta\App\Exception\MiddlewarePipeException;
use Componenta\Http\Middleware\Exception\MiddlewareResolutionExceptionInterface;
use Componenta\Http\Middleware\MiddlewareFactory;
use Psr\Http\Server\MiddlewareInterface;

/** Per-application middleware registrations for HTTP runtimes. */
trait RegistersMiddleware
{
    private readonly MiddlewareFactory $middlewareFactory;

    /** @var list<array{middleware: MiddlewareInterface, priority: int, order: int}> */
    private array $middlewares = [];

    /** @throws MiddlewarePipeException */
    public function pipe(mixed $middleware, int $priority = 0): void
    {
        try {
            $resolved = $this->middlewareFactory->createMiddleware($middleware);
        } catch (MiddlewareResolutionExceptionInterface $exception) {
            $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];

            throw new MiddlewarePipeException(
                $exception->definitionType,
                $caller['file'] ?? 'unknown',
                $caller['line'] ?? 0,
                $exception,
            );
        }

        $this->middlewares[] = [
            'middleware' => $resolved,
            'priority' => $priority,
            'order' => count($this->middlewares),
        ];
    }

    /** @return list<MiddlewareInterface> */
    private function orderedMiddleware(): array
    {
        return MiddlewareOrder::sort($this->middlewares);
    }
}
