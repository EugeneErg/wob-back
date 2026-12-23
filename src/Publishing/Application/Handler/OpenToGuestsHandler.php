<?php

declare(strict_types=1);

namespace Wob\Publishing\Application\Handler;

use Illuminate\Database\ConnectionInterface;
use Wob\Identity\Application\Query\SiteOwners;
use Wob\Shared\Domain\Exception\AccessDenied;
use Wob\Shared\Domain\Exception\InvariantViolation;
use Wob\Shared\Domain\Exception\NotFound;

/**
 * Open a released story to people who have not signed in, or close it again.
 *
 * The site's owner decides, not the author: it is the front window of the whole
 * site, and an author's own say would fill it with everybody's first attempt.
 */
final readonly class OpenToGuestsHandler
{
    public function __construct(private SiteOwners $owners, private ConnectionInterface $db)
    {
    }

    public function __invoke(string $userId, string $storyId, bool $open): void
    {
        if (!$this->owners->include($userId)) {
            throw new AccessDenied('Only the owner of the site chooses what guests see');
        }

        $story = $this->db->table('stories')
            ->where('public_id', $storyId)
            ->value('id') ?? throw NotFound::of('Story', $storyId);

        // Nothing for a guest to play is nothing to open. Closing is always
        // allowed: it can only take away.
        $released = $this->db->table('releases')
            ->where('story_id', $story)
            ->whereNotNull('author_cleared_at')
            ->exists();

        if ($open && !$released) {
            throw InvariantViolation::because('This story has no version its author has finished');
        }

        $this->db->table('stories')->where('id', $story)->update(['open_to_guests' => $open]);
    }
}
