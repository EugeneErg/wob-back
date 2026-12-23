<?php

declare(strict_types=1);

namespace Wob\Publishing\Application\Handler;

use Wob\Publishing\Domain\Repository\LevelLinkRepository;
use Wob\Publishing\Domain\Repository\ReleaseRepository;
use Wob\Publishing\Domain\ValueObject\LinkCode;
use Wob\Publishing\Domain\ValueObject\ReleaseId;
use Wob\Shared\Domain\Exception\InvariantViolation;
use Wob\Shared\Domain\Exception\NotFound;

/**
 * Give out the link to a released level.
 *
 * Anyone signed in may, not only the author: whoever may play a level may invite
 * somebody to beat their time on it.
 */
final readonly class ShareLevelHandler
{
    public function __construct(private ReleaseRepository $releases, private LevelLinkRepository $links)
    {
    }

    public function __invoke(ReleaseId $releaseId, string $levelId): LinkCode
    {
        $release = $this->releases->get($releaseId);

        // The same rule as for the catalogue: a version its author has not
        // finished is not ready for strangers, by a link or otherwise.
        if (!$release->isClearedByAuthor()) {
            throw InvariantViolation::because('The author has not finished this version yet, so it cannot be shared');
        }

        // On a map, not merely in the snapshot: a level nobody can reach is a
        // draft the author left behind.
        if (!in_array($levelId, $release->content->playableLevelIds(), true)) {
            throw NotFound::of('Level', $levelId);
        }

        return $this->links->linkTo($releaseId, $levelId);
    }
}
