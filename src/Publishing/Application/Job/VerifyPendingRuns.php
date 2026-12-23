<?php

declare(strict_types=1);

namespace Wob\Publishing\Application\Job;

use Illuminate\Database\ConnectionInterface;
use Psr\Log\LoggerInterface;
use Wob\Achievements\Application\Handler\GrantAwards;
use Wob\Publishing\Domain\Repository\ReleaseRepository;
use Wob\Publishing\Domain\Repository\SpeedrunRecordRepository;
use Wob\Publishing\Domain\Service\RunVerifier;
use Wob\Publishing\Domain\ValueObject\ReleaseId;
use Wob\Shared\Domain\Clock;

/**
 * Re-runs the records nobody has checked yet.
 *
 * Out of band rather than during submission, and the reason is the player: a
 * level ends with a panel that should appear at once, and replaying a run takes
 * as long as playing it did. Verification that blocked the response would make
 * finishing a hard level feel like the game had frozen.
 *
 * Rejected runs leave every board but stay in the table with the reason. They used
 * to be deleted, on the grounds that a false time has no business on a board —
 * true, but a refusal is not always the runner's doing: a browser that rounds a
 * sine differently is enough for an honest run not to reproduce. Deleting those
 * destroyed the only evidence of what went wrong.
 */
final readonly class VerifyPendingRuns
{
    public function __construct(
        private SpeedrunRecordRepository $records,
        private ReleaseRepository $releases,
        private RunVerifier $verifier,
        private ConnectionInterface $db,
        private GrantAwards $awards,
        private Clock $clock,
        private ?LoggerInterface $log = null,
    ) {
    }

    /** @return array{checked: int, genuine: int, rejected: int, unavailable: int} */
    public function __invoke(int $batch = 50): array
    {
        $pending = $this->db->table('speedrun_records')
            ->whereNull('verified_at')
            ->whereNull('rejected_at')
            // Never tried first, then whoever has waited longest since the last
            // try. By age alone, fifty runs nobody can check would hold the
            // front of the queue forever and nothing behind them would be seen.
            ->orderByRaw('checked_at asc nulls first')
            ->orderBy('created_at')
            ->limit($batch)
            ->pluck('id');

        $tally = ['checked' => 0, 'genuine' => 0, 'rejected' => 0, 'unavailable' => 0];

        foreach ($pending as $id) {
            $record = $this->records->find((string) $id);

            if ($record === null) {
                continue;
            }

            $release = $this->releases->find($record->releaseId);

            if ($release === null) {
                continue;
            }

            $result = $this->verifier->verify($record, $release->content);
            $tally['checked']++;
            $this->touch($record->id, []);

            // Undecided means the checker could not answer — it was down, or it
            // replied with something unreadable. The record is left exactly as
            // it was, to be picked up on the next pass. Treating this as a
            // rejection would throw away honest times whenever a service
            // restarted; treating it as a pass would let a cheat through by
            // taking the checker offline.
            if (!$result->decided) {
                $tally['unavailable']++;
                $this->log?->warning('Could not verify a run', ['record' => $id, 'why' => $result->reason]);

                continue;
            }

            if ($result->genuine) {
                $this->touch($record->id, ['verified_at' => $this->clock->now()]);
                $this->awards->afterRunVerified(
                    $record->runnerId,
                    $record->releaseId->value,
                    $record->scope,
                    $record->targetPublicId,
                    $record->category,
                );

                $tally['genuine']++;

                continue;
            }

            $this->log?->info('Run rejected on replay', [
                'record' => $id,
                'reason' => $result->reason,
                'claimed' => $record->ticks,
                'actual' => $result->actualTicks,
            ]);

            $this->touch($record->id, [
                'rejected_at' => $this->clock->now(),
                'rejected_reason' => substr((string) $result->reason, 0, 64),
            ]);
            $tally['rejected']++;
        }

        return $tally;
    }

    /** @param array<string, mixed> $outcome */
    private function touch(string $id, array $outcome): void
    {
        $this->db->table('speedrun_records')->where('id', $id)->update([
            ...$outcome,
            'checked_at' => $this->clock->now(),
            'updated_at' => $this->clock->now(),
        ]);
    }
}
