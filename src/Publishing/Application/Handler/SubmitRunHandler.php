<?php

declare(strict_types=1);

namespace Wob\Publishing\Application\Handler;

use Ramsey\Uuid\Uuid;
use Wob\Publishing\Application\Command\SubmitRun;
use Wob\Publishing\Domain\Model\SpeedrunRecord;
use Wob\Publishing\Domain\Repository\ReleaseRepository;
use Wob\Publishing\Domain\Repository\SpeedrunRecordRepository;
use Wob\Publishing\Domain\ValueObject\InputLog;
use Wob\Publishing\Domain\ValueObject\ReleaseId;
use Wob\Publishing\Domain\ValueObject\RunSegment;
use Wob\Shared\Domain\Clock;
use Wob\Shared\Domain\Exception\InvariantViolation;
use Wob\Shared\Domain\Exception\NotFound;

/**
 * Take in a finished run.
 *
 * What is checked here is that the run refers to something real: a release that
 * exists, and a level or chapter that release actually contains. What is NOT
 * checked is whether the time is honest — that needs replaying the input
 * through the same physics, which only the game's own solver can do, and it
 * runs in Node rather than here.
 *
 * So a record arrives unverified and says so. The check is deliberately not
 * faked in the meantime: a plausibility heuristic on the server would give the
 * appearance of verification while catching nothing a determined cheat could
 * not walk around, and the board would present its results as though they had
 * been confirmed.
 */
final readonly class SubmitRunHandler
{
    public function __construct(
        private ReleaseRepository $releases,
        private SpeedrunRecordRepository $records,
        private Clock $clock,
    ) {
    }

    public function __invoke(SubmitRun $command): SpeedrunRecord
    {
        $releaseId = new ReleaseId($command->releaseId);
        $release = $this->releases->get($releaseId);

        if (!$release->isClearedByAuthor()) {
            throw InvariantViolation::because('This version is not open for runs yet');
        }

        $this->assertTargetExists($release, $command);

        $segments = array_map(
            static fn (mixed $s): RunSegment => RunSegment::fromArray(is_array($s) ? $s : []),
            array_values($command->segments),
        );

        // Without its visits a chapter or story run cannot be replayed, and it
        // would be refused later, out of sight. Better said now.
        if ($command->scope !== SpeedrunRecord::SCOPE_LEVEL && $segments === []) {
            throw InvariantViolation::because(sprintf('A %s run must carry its visits', $command->scope));
        }

        $record = new SpeedrunRecord(
            Uuid::uuid4()->toString(),
            $releaseId,
            $command->runnerId,
            $command->scope,
            $command->targetId,
            $command->category,
            $command->ticks,
            InputLog::fromArray($command->input)->events,
            $command->seed,
            $command->rulesVersion,
            $this->clock->now(),
            segments: $segments,
            checks: $command->checks,
        );

        $this->records->save($record);

        return $record;
    }

    private function assertTargetExists(object $release, SubmitRun $command): void
    {
        if ($command->scope === SpeedrunRecord::SCOPE_STORY) {
            return;
        }

        $found = $command->scope === SpeedrunRecord::SCOPE_LEVEL
            ? $release->content->level((string) $command->targetId)
            : $release->content->chapter((string) $command->targetId);

        if ($found === null) {
            throw NotFound::of(ucfirst($command->scope), (string) $command->targetId);
        }
    }
}
