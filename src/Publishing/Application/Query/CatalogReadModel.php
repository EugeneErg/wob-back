<?php

declare(strict_types=1);

namespace Wob\Publishing\Application\Query;

use Wob\Publishing\Domain\ValueObject\ReleaseId;

/**
 * What there is to play.
 *
 * The frontend ships with no stories at all now — every level a player sees
 * came from here. That is what makes the gate real rather than cosmetic: there
 * is nothing in the bundle to unlock.
 */
interface CatalogReadModel
{
    /**
     * Stories in the canon, oldest crown first.
     *
     * @return list<array<string, mixed>>
     */
    public function canon(): array;

    /**
     * Published stories that have not made canon yet — playable, gathering the
     * votes that might get them there.
     *
     * @return list<array<string, mixed>>
     */
    public function published(): array;

    /**
     * What a signed-out visitor may see: the stories the site's owner has opened
     * to guests, and the first canonical one as a taste — marked
     * `preview`, because only a single level of it comes. The rest of the canon
     * is not mentioned.
     *
     * @return array{canon: list<array<string, mixed>>, published: list<array<string, mixed>>}
     */
    public function forVisitor(): array;

    /**
     * A story's playable content, as the given player is allowed to have it.
     *
     * @return array<string, mixed>|null
     */
    public function play(string $storyId, ?string $playerId): ?array;

    /**
     * Один уровень со всем, что ему нужно, — когда его открывают.
     *
     * Отдельно от `play`, потому что это разные мгновения: карту смотрят до
     * выбора, уровень берут после. Возит она и сущности, и ассеты этого
     * уровня — без них его не показать.
     *
     * Null, если уровня нет или этому человеку он не полагается.
     *
     * @return array<string, mixed>|null
     */
    public function level(string $storyId, string $levelId, ?string $playerId): ?array;

    /**
     * Один уровень названного выпуска — для того, кто пришёл по ссылке.
     *
     * Без вопроса «кто спрашивает»: разрешением служит сама ссылка, и проверять
     * её надо до этого вызова.
     *
     * @return array<string, mixed>|null
     */
    public function linked(ReleaseId $releaseId, string $levelId): ?array;
}
