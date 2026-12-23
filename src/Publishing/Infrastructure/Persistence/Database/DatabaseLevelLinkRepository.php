<?php

declare(strict_types=1);

namespace Wob\Publishing\Infrastructure\Persistence\Database;

use Illuminate\Database\ConnectionInterface;
use Wob\Publishing\Domain\Repository\LevelLinkRepository;
use Wob\Publishing\Domain\ValueObject\LinkCode;
use Wob\Publishing\Domain\ValueObject\ReleaseId;
use Wob\Shared\Domain\Clock;

final readonly class DatabaseLevelLinkRepository implements LevelLinkRepository
{
    public function __construct(private ConnectionInterface $db, private Clock $clock)
    {
    }

    public function linkTo(ReleaseId $releaseId, string $levelPublicId): LinkCode
    {
        // Insert first, read after: two people pressing Share at the same moment
        // must come away with the same link, and the unique index settles that.
        $this->db->table('level_links')->insertOrIgnore([
            'code' => LinkCode::next()->value,
            'release_id' => $releaseId->value,
            'level_public_id' => $levelPublicId,
            'created_at' => $this->clock->now(),
        ]);

        $code = LinkCode::tryFrom((string) $this->db->table('level_links')
            ->where('release_id', $releaseId->value)
            ->where('level_public_id', $levelPublicId)
            ->value('code'));

        return $code ?? throw new \RuntimeException('The link was not stored');
    }

    public function resolve(LinkCode $code): ?array
    {
        $row = $this->db->table('level_links')->where('code', $code->value)->first();

        return $row === null ? null : [
            'releaseId' => new ReleaseId($row->release_id),
            'levelId' => (string) $row->level_public_id,
        ];
    }
}
