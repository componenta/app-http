<?php

declare(strict_types=1);

namespace Componenta\App\Server;

use Psr\Http\Server\MiddlewareInterface;

/** Shared middleware ordering for HTTP runtimes. */
final class MiddlewareOrder
{
    /**
     * Returns middleware in descending priority and ascending registration order.
     *
     * @param list<array{middleware: MiddlewareInterface, priority: int, order: int}> $registrations
     * @return list<MiddlewareInterface>
     */
    public static function sort(array $registrations): array
    {
        usort(
            $registrations,
            static fn (array $left, array $right): int => $right['priority'] <=> $left['priority']
                ?: $left['order'] <=> $right['order'],
        );

        return array_column($registrations, 'middleware');
    }
}
