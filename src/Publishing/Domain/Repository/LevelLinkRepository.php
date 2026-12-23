<?php

declare(strict_types=1);

namespace Wob\Publishing\Domain\Repository;

use Wob\Publishing\Domain\ValueObject\LinkCode;
use Wob\Publishing\Domain\ValueObject\ReleaseId;

interface LevelLinkRepository
{
    /** The link to this level, made on the first request and the same ever after. */
    public function linkTo(ReleaseId $releaseId, string $levelPublicId): LinkCode;

    /** @return array{releaseId: ReleaseId, levelId: string}|null */
    public function resolve(LinkCode $code): ?array;
}
