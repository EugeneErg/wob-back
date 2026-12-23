<?php

declare(strict_types=1);

namespace Wob\Publishing\Domain\ValueObject;

use JsonSerializable;
use Wob\Shared\Domain\Exception\InvariantViolation;

/**
 * One visit to a level inside a chapter or story run.
 *
 * Failed visits are here as well: they took time, and the time of the run is the
 * sum of all of them. The node is named next to the level because a level may
 * stand on the map more than once, and what a visit opens depends on where it
 * was entered from.
 */
final readonly class RunSegment implements JsonSerializable
{
    /**
     * @param list<int|float> $input
     * @param list<int> $checks
     */
    private function __construct(
        public string $levelId,
        public string $nodeId,
        public int $seed,
        public int $ticks,
        public bool $finished,
        public array $input,
        public array $checks,
    ) {
    }

    /** @param array<mixed> $raw */
    public static function fromArray(array $raw): self
    {
        $levelId = $raw['levelId'] ?? null;
        $nodeId = $raw['nodeId'] ?? null;
        $seed = $raw['seed'] ?? null;
        $ticks = $raw['ticks'] ?? null;
        $finished = $raw['finished'] ?? null;
        $input = $raw['input'] ?? null;
        $checks = $raw['checks'] ?? [];

        if (!is_string($levelId) || $levelId === '' || !is_string($nodeId) || $nodeId === '') {
            throw InvariantViolation::because('A visit must say which level, and where on the map');
        }

        if (!is_int($seed) || !is_int($ticks) || $ticks < 0 || !is_bool($finished) || !is_array($input)) {
            throw InvariantViolation::because('A visit must carry its seed, time, outcome and input');
        }

        return new self(
            $levelId,
            $nodeId,
            $seed,
            $ticks,
            $finished,
            InputLog::fromArray($input)->events,
            is_array($checks) ? array_values(array_filter($checks, is_int(...))) : [],
        );
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return get_object_vars($this);
    }
}
