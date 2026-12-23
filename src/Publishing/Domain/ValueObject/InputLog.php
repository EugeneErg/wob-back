<?php

declare(strict_types=1);

namespace Wob\Publishing\Domain\ValueObject;

use Wob\Shared\Domain\Exception\InvariantViolation;

/**
 * What the player did: a flat list of tick, kind, x, y, tick, kind, x, y…
 *
 * Coordinates are fractional, to a thousandth of a pixel, and must stay that
 * way. Rounding one to a whole pixel puts the ball somewhere else, and the
 * replay ends differently from the run it is supposed to confirm.
 *
 * Checked here, in one pass, rather than with a wildcard validation rule: a long
 * run is hundreds of thousands of numbers, and the validator builds a rule for
 * each of them.
 */
final readonly class InputLog
{
    private const FIELDS = 4;
    private const LAST_KIND = 3;

    /** @param list<int|float> $events */
    private function __construct(public array $events)
    {
    }

    /** @param array<mixed> $raw */
    public static function fromArray(array $raw): self
    {
        if (!array_is_list($raw) || count($raw) % self::FIELDS !== 0) {
            throw InvariantViolation::because('An input log is a flat list of tick, kind, x, y');
        }

        $events = [];
        $tick = 0;

        foreach ($raw as $i => $value) {
            if (!is_int($value) && !is_float($value)) {
                throw InvariantViolation::because('An input log holds numbers only');
            }

            $field = $i % self::FIELDS;

            if ($field === 0) {
                if (!is_int($value) || $value < $tick) {
                    throw InvariantViolation::because('Input must be in the order it happened');
                }

                $tick = $value;
            }

            if ($field === 1 && (!is_int($value) || $value < 0 || $value > self::LAST_KIND)) {
                throw InvariantViolation::because('Unknown kind of input');
            }

            $events[] = $value;
        }

        return new self($events);
    }
}
