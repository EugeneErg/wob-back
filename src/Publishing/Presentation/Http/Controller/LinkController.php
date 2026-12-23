<?php

declare(strict_types=1);

namespace Wob\Publishing\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Wob\Publishing\Application\Handler\ShareLevelHandler;
use Wob\Publishing\Application\Query\CatalogReadModel;
use Wob\Publishing\Domain\Repository\LevelLinkRepository;
use Wob\Publishing\Domain\ValueObject\LinkCode;
use Wob\Publishing\Domain\ValueObject\ReleaseId;

/** One level by a link: giving the link out, and opening it. */
final readonly class LinkController
{
    public function __construct(
        private ShareLevelHandler $share,
        private LevelLinkRepository $links,
        private CatalogReadModel $catalog,
    ) {
    }

    public function store(string $releaseId, string $levelId): JsonResponse
    {
        return new JsonResponse(['code' => ($this->share)(new ReleaseId($releaseId), $levelId)->value]);
    }

    public function show(string $code): JsonResponse
    {
        $known = LinkCode::tryFrom($code);
        $target = $known === null ? null : $this->links->resolve($known);
        $level = $target === null ? null : $this->catalog->linked($target['releaseId'], $target['levelId']);

        return $level === null
            ? new JsonResponse(['error' => ['code' => 'not_found', 'message' => 'No such link']], 404)
            : new JsonResponse($level);
    }
}
