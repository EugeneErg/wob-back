<?php

declare(strict_types=1);

namespace Wob\Publishing\Infrastructure\Verification;

use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use stdClass;
use Throwable;
use Wob\Library\Application\Query\AssetsForContent;
use Wob\Library\Domain\Model\Asset;
use Wob\Publishing\Domain\Model\SpeedrunRecord;
use Wob\Publishing\Domain\Service\RunVerifier;
use Wob\Publishing\Domain\Service\VerificationResult;
use Wob\Publishing\Domain\ValueObject\ContentSnapshot;
use Wob\Publishing\Domain\ValueObject\RunSegment;

/**
 * Talks to the Node service that owns the physics.
 *
 * The level travels with the request rather than being fetched by the verifier.
 * That keeps the service stateless and, more to the point, keeps the question
 * unambiguous: the run is checked against the exact frozen bytes this release
 * contains, not against whatever the verifier would have looked up for itself.
 */
final readonly class HttpRunVerifier implements RunVerifier
{
    public function __construct(
        private string $endpoint,
        private AssetsForContent $assets,
        private ClientInterface $http,
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
    ) {
    }

    public function verify(SpeedrunRecord $record, ContentSnapshot $content): VerificationResult
    {
        if ($this->endpoint === '') {
            return VerificationResult::unavailable('no verifier configured');
        }

        $levels = $this->levelsOf($record, $content);

        if ($levels === null) {
            // Not a service failure: the release genuinely does not contain what
            // this run claims to be against.
            return VerificationResult::rejected('unknown-level');
        }

        $payload = [
            'scope' => $record->scope,
            'target' => $record->targetPublicId,
            'category' => $record->category,
            'ticks' => $record->ticks,
            'rulesVersion' => $record->rulesVersion,
            // A level names its assets instead of holding them, and the worker
            // has no shelf to look them up on.
            'assets' => array_map(
                static fn (Asset $a): array => ['id' => $a->id->value, 'entities' => $a->entities()],
                ($this->assets)($levels),
            ),
        ];

        $payload += $record->scope === SpeedrunRecord::SCOPE_LEVEL
            ? [
                'level' => $levels[0],
                'seed' => $record->seed,
                'input' => $record->input,
                'checks' => $record->checks,
            ]
            : [
                // The map travels too: whether the route was open, and whether it
                // amounts to a finished chapter, is part of what is checked.
                'story' => ['start' => $content->startNodeId, 'chapters' => $content->chapters],
                'levels' => $levels,
                'segments' => $record->segments,
            ];

        $payload = json_encode($payload, JSON_THROW_ON_ERROR);

        try {
            $request = $this->requests->createRequest('POST', $this->endpoint)
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream($payload));

            $response = $this->http->sendRequest($request);
        } catch (Throwable $e) {
            return VerificationResult::unavailable($e->getMessage());
        }

        if ($response->getStatusCode() !== 200) {
            return VerificationResult::unavailable('verifier returned ' . $response->getStatusCode());
        }

        try {
            $body = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return VerificationResult::unavailable('unreadable reply');
        }

        if (($body['ok'] ?? false) === true) {
            return VerificationResult::genuine((int) $body['ticks']);
        }

        // The verifier distinguishes "this run is wrong" from "I cannot check
        // this run", and so must we. A record whose engine version is not
        // available is not a forgery — it is a run from a build we no longer
        // carry, and deleting it would punish the runner for our housekeeping.
        if (($body['undecided'] ?? false) === true) {
            return VerificationResult::unavailable((string) ($body['reason'] ?? 'undecided'));
        }

        return VerificationResult::rejected(
            (string) ($body['reason'] ?? 'rejected'),
            isset($body['ticks']) ? (int) $body['ticks'] : null,
        );
    }

    /**
     * Every level the run went through, or null if one of them is not here.
     *
     * @return non-empty-list<stdClass>|null
     */
    private function levelsOf(SpeedrunRecord $record, ContentSnapshot $content): ?array
    {
        $ids = $record->scope === SpeedrunRecord::SCOPE_LEVEL
            ? [(string) $record->targetPublicId]
            : array_unique(array_map(static fn (RunSegment $s): string => $s->levelId, $record->segments));

        $levels = [];

        foreach ($ids as $id) {
            $level = $content->level($id);

            if ($level === null) {
                return null;
            }

            $levels[] = $level;
        }

        return $levels === [] ? null : $levels;
    }
}
