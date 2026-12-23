<?php

declare(strict_types=1);

namespace Wob\Publishing\Presentation\Http\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Wob\Identity\Application\Query\SiteOwners;
use Wob\Publishing\Application\Handler\OpenToGuestsHandler;
use Wob\Publishing\Application\Query\CatalogReadModel;

/**
 * What there is to play, and the content to play it with.
 *
 * Open to signed-out visitors on purpose, and trimmed for them just as
 * deliberately: they get the first canonical story and, inside it, one level —
 * plus, whole, whatever the site's owner has opened to them.
 * The trimming happens in the read model rather than here, so there is no
 * route to the full content that skips it.
 */
final readonly class CatalogController
{
    public function __construct(
        private CatalogReadModel $catalog,
        private SiteOwners $owners,
        private OpenToGuestsHandler $openToGuests,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $playerId = $this->playerId($request);

        if ($playerId === null) {
            return new JsonResponse([...$this->catalog->forVisitor(), 'preview' => true]);
        }

        return new JsonResponse([
            'canon' => $this->catalog->canon(),
            'published' => $this->catalog->published(),
            'preview' => false,
            // Asked here rather than remembered at sign-in: the client keeps
            // its idea of who is signed in for weeks, and a new owner would
            // not see their buttons until the next sign-in.
            'owner' => $this->owners->include($playerId),
        ]);
    }

    public function guests(Request $request, string $storyId): JsonResponse
    {
        $data = $request->validate(['open' => ['required', 'boolean']]);
        $open = (bool) $data['open'];

        ($this->openToGuests)((string) $request->attributes->get('ownerId'), $storyId, $open);

        return new JsonResponse(['id' => $storyId, 'openToGuests' => $open]);
    }

    public function play(Request $request, string $storyId): JsonResponse
    {
        $story = $this->catalog->play($storyId, $this->playerId($request));

        if ($story === null) {
            // The same answer whether the story does not exist or is not on
            // offer to this visitor. Telling them apart would let anyone map
            // the catalogue by guessing ids.
            return new JsonResponse(
                ['error' => ['code' => 'not_found', 'message' => 'No such story']],
                404,
            );
        }

        return new JsonResponse($story);
    }

    /**
     * Один уровень со всем, что ему нужно.
     *
     * Отдельно от `play`, потому что это разные мгновения: карту смотрят до
     * выбора, уровень берут после. И тот же ответ на «нет такого», что и у
     * истории: не существует и не полагается выглядят одинаково, иначе по
     * ответам можно было бы перебрать чужое содержимое.
     */
    public function level(Request $request, string $storyId, string $levelId): JsonResponse
    {
        $level = $this->catalog->level($storyId, $levelId, $this->playerId($request));

        if ($level === null) {
            return new JsonResponse(
                ['error' => ['code' => 'not_found', 'message' => 'No such level']],
                404,
            );
        }

        return new JsonResponse($level);
    }

    /**
     * The signed-in player, or null.
     *
     * Read from the guard rather than from the middleware attribute, because
     * these routes are open: ResolveDomainUser never ran, and its absence is
     * exactly what "signed out" means here.
     */
    private function playerId(Request $request): ?string
    {
        $id = auth()->guard('web')->id();

        return $id === null ? null : (string) $id;
    }
}
