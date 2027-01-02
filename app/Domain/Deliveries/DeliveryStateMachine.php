<?php

namespace App\Domain\Deliveries;

/** The only place that knows which status may follow which. */
final class DeliveryStateMachine
{
    private const FORWARD = ['pending' => 'packed', 'packed' => 'on_the_way', 'on_the_way' => 'delivered'];

    /** A customer who collects the goods never has them "on the way". */
    private const FORWARD_PICKUP = ['pending' => 'packed', 'packed' => 'delivered'];

    public static function next(string $method, string $from): ?string
    {
        return self::path($method)[$from] ?? null;
    }

    public static function previous(string $method, string $from): ?string
    {
        return array_search($from, self::path($method), true) ?: null;
    }

    /** Permission a move needs, or null when the move is not allowed. */
    public static function permissionFor(string $method, string $from, string $to): ?string
    {
        return match (true) {
            $to === 'cancelled' => in_array($from, ['pending', 'packed', 'on_the_way'], true) ? 'delivery.cancel' : null,
            self::next($method, $from) === $to => 'delivery.update',
            self::previous($method, $from) === $to => $from === 'delivered' ? 'delivery.reopen' : 'delivery.update',
            default => null,
        };
    }

    /** @return array<string, string> */
    private static function path(string $method): array
    {
        return $method === 'pickup' ? self::FORWARD_PICKUP : self::FORWARD;
    }
}
