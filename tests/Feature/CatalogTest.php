<?php

declare(strict_types=1);

namespace Wob\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;
use Wob\Library\Domain\Model\Chapter;
use Wob\Library\Domain\Model\Level;
use Wob\Library\Domain\Model\Story;
use Wob\Library\Domain\Repository\StoryRepository;
use Wob\Library\Domain\ValueObject\ChapterId;
use Wob\Library\Domain\ValueObject\Dimensions;
use Wob\Library\Domain\ValueObject\EntityPlacement;
use Wob\Library\Domain\ValueObject\Gravity;
use Wob\Library\Domain\ValueObject\LevelId;
use Wob\Library\Domain\ValueObject\MapNode;
use Wob\Library\Domain\ValueObject\NodeId;
use Wob\Library\Domain\ValueObject\OwnerId;
use Wob\Library\Domain\ValueObject\StoryId;
use Wob\Publishing\Application\Command\PublishRelease;
use Wob\Publishing\Application\Handler\PublishReleaseHandler;
use Wob\Publishing\Domain\Model\Release;
use Wob\Publishing\Domain\Repository\ReleaseRepository;
use Wob\Tests\TestCase;

/**
 * What a signed-out visitor is given.
 *
 * The frontend ships with no stories in it at all, so this is the only source
 * of anything playable. That makes these tests the gate: whatever comes back
 * here is exactly what a browser can reach, and anything withheld is
 * genuinely out of reach rather than merely hidden.
 */
final class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private string $authorId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authorId = $this->makeUser('author@example.com');
    }

    public function testAVisitorIsOfferedTheFirstCanonicalStoryOnly(): void
    {
        $this->crown('story-one', 'The first one');
        $this->crown('story-two', 'The second one');

        $body = $this->getJson('/api/catalog')->assertOk()->json();

        self::assertTrue($body['preview']);
        self::assertCount(1, $body['canon'], 'a taste is one story, not a shelf');
        self::assertSame('story-one', $body['canon'][0]['id']);
        self::assertSame([], $body['published'], 'uncrowned stories are not on offer at all');
    }

    /**
     * The heart of it: the levels beyond the first are not in the response.
     * A locked level that arrives in the payload is not locked — the client is
     * a browser, and everything it is handed it can read.
     */
    public function testAVisitorReceivesOneLevelAndNoMore(): void
    {
        $this->crown('story-one', 'The first one');

        $body = $this->getJson('/api/catalog/story-one')->assertOk()->json();

        self::assertTrue($body['preview']);
        self::assertCount(1, $body['levels']);
        self::assertSame('lvl-1-1', $body['levels'][0]['id']);

        // The map still shows what is ahead. The reason to sign in is far more
        // persuasive visible than described, so the node ids are there — what
        // is missing is anything to play.
        self::assertCount(1, $body['chapters']);
        self::assertCount(3, $body['chapters'][0]['nodes']);

        // Nothing but the first level has any content in the payload. The ids
        // of the others appear on the map, and that is all they are: names of
        // levels the browser has never been given.
        $shipped = array_column($body['levels'], 'id');
        self::assertSame(['lvl-1-1'], $shipped);

        // Сущностей в пакете истории нет ни у кого, и у гостя тоже: они едут
        // с уровнем, когда его открывают. Здесь проверяется не это, а то, что
        // гостю ОТДАННЫЙ уровень играбелен, а остальные — нет.
        foreach ($body['levels'] as $level) {
            self::assertArrayNotHasKey('entities', $level);
        }

        // Открыть свой уровень гость может — иначе отдавать его незачем.
        $this->getJson('/api/catalog/story-one/levels/lvl-1-1')
            ->assertOk()
            ->assertJsonPath('level.id', 'lvl-1-1');

        // А соседний по карте — нет. Имя он на карте видит, содержимого не
        // получает ни общим пакетом, ни отдельной ручкой: гейт, к которому
        // есть второй путь, — не гейт.
        $this->getJson('/api/catalog/story-one/levels/lvl-1-2')->assertStatus(404);
    }

    public function testAVisitorCannotReachTheSecondCanonicalStoryByGuessingItsId(): void
    {
        $this->crown('story-one', 'The first one');
        $this->crown('story-two', 'The second one');

        $this->getJson('/api/catalog/story-two')->assertStatus(404);
    }

    public function testSigningInOpensTheWholeStory(): void
    {
        $this->crown('story-one', 'The first one');
        $this->crown('story-two', 'The second one');
        $this->signIn();

        $body = $this->getJson('/api/catalog/story-one')->assertOk()->json();

        self::assertFalse($body['preview']);
        self::assertCount(9, $body['levels']);
        self::assertCount(3, $body['chapters']);

        $catalog = $this->getJson('/api/catalog')->assertOk()->json();
        self::assertCount(2, $catalog['canon']);
        self::assertFalse($catalog['preview']);

        $this->getJson('/api/catalog/story-two')->assertOk();
    }

    /** An uncrowned story is playable once signed in — that is how it gathers votes. */
    public function testPublishedButUncrownedStoriesAppearOnlyForSignedInPlayers(): void
    {
        $this->publishOnly('story-new', 'Waiting for votes');

        $this->getJson('/api/catalog')->assertOk()->assertJsonPath('published', []);

        $this->signIn();

        $body = $this->getJson('/api/catalog')->assertOk()->json();
        self::assertCount(1, $body['published']);
        self::assertSame('story-new', $body['published'][0]['id']);
    }

    /** A story nobody has cleared is not on offer, however published it looks. */
    public function testAStoryItsAuthorHasNotFinishedIsNotListed(): void
    {
        $this->authorStory('story-raw', 'Unfinished');
        app(PublishReleaseHandler::class)(new PublishRelease($this->authorId, 'story-raw'));

        $this->signIn();

        $this->getJson('/api/catalog')->assertOk()->assertJsonPath('published', []);
    }

    /** A link opens its level to a stranger, and nothing but its level. */
    public function testALinkOpensOneLevelWithoutSigningIn(): void
    {
        $release = $this->publishOnly('story-linked', 'Linked');
        $this->signIn();
        $level = $release->content->playableLevelIds()[1];
        $code = $this->share($release, $level)->assertOk()->json('code');

        // Everybody who shares it shares the same link.
        self::assertSame($code, $this->share($release, $level)->json('code'));
        self::assertNotSame($code, $this->share($release, $release->content->playableLevelIds()[0])->json('code'));

        $this->signOutForGood();
        $body = $this->getJson("/api/links/{$code}")->assertOk()->json();

        self::assertSame($level, $body['level']['id']);
        self::assertNotEmpty($body['level']['entities']);
        self::assertSame($release->id->value, $body['releaseId']);
        self::assertSame('Linked', $body['story']['title']);
        self::assertArrayHasKey('assets', $body);
        self::assertArrayNotHasKey('chapters', $body);

        // The shelf has not grown for them, nor has the story opened.
        self::assertSame([], $this->getJson('/api/catalog')->json('published'));
        $this->getJson('/api/catalog/story-linked')->assertStatus(404);
    }

    public function testOnlyASignedInPlayerGivesLinksOut(): void
    {
        $release = $this->publishOnly('story-linked', 'Linked');

        $this->share($release, $release->content->playableLevelIds()[0])->assertStatus(401);
        $this->getJson('/api/links/nosuchcode')->assertStatus(404);
        $this->getJson('/api/links/' . $release->id->value)->assertStatus(404);
    }

    public function testAVersionItsAuthorHasNotFinishedCannotBeShared(): void
    {
        $this->authorStory('story-raw', 'Raw');
        $release = app(PublishReleaseHandler::class)(new PublishRelease($this->authorId, 'story-raw'));
        $this->signIn();

        $this->share($release, $release->content->playableLevelIds()[0])->assertStatus(422);
        $this->share($this->publishOnly('story-ok', 'Ok'), 'lvl-nowhere')->assertStatus(404);
    }

    public function testTheOwnerOpensAStoryToGuests(): void
    {
        config(['wob.owners' => 'someone@else.com, Player@Example.com']);
        $this->publishOnly('story-open', 'Open to all');
        $this->publishOnly('story-shut', 'Not this one');
        $this->crown('story-canon', 'The canon');
        $this->signIn();

        $shelf = $this->getJson('/api/catalog')->assertOk()->json();
        self::assertTrue($shelf['owner']);
        self::assertFalse($shelf['published'][0]['openToGuests']);

        $this->open('story-open', true)->assertOk()->assertJsonPath('openToGuests', true);
        $this->open('story-open', true)->assertOk();
        $this->signOutForGood();

        $shelf = $this->getJson('/api/catalog')->assertOk()->json();
        self::assertSame(['story-open'], array_column($shelf['published'], 'id'));
        self::assertSame(['story-canon'], array_column($shelf['canon'], 'id'));
        self::assertTrue($shelf['canon'][0]['preview']);
        self::assertArrayNotHasKey('owner', $shelf);

        // Whole, down to the last level, by either route.
        $body = $this->getJson('/api/catalog/story-open')->assertOk()->json();
        self::assertFalse($body['preview']);
        self::assertCount(9, $body['levels']);
        $this->getJson('/api/catalog/story-open/levels/lvl-3-3')->assertOk();

        // One opened, and nothing beside it.
        $this->getJson('/api/catalog/story-shut')->assertStatus(404);
        self::assertCount(1, $this->getJson('/api/catalog/story-canon')->json('levels'));

        $this->signIn();
        $this->open('story-open', false)->assertOk();
        $this->signOutForGood();
        self::assertSame([], $this->getJson('/api/catalog')->json('published'));
        $this->getJson('/api/catalog/story-open')->assertStatus(404);
        $this->getJson('/api/catalog/story-open/levels/lvl-1-1')->assertStatus(404);
    }

    /** The canon's taste and an opened canonical story must not both be listed. */
    public function testAnOpenedCanonicalStoryIsListedOnceAndWhole(): void
    {
        $this->crown('story-one', 'The first one');
        $this->crown('story-two', 'The second one');
        DB::table('stories')->where('public_id', 'story-one')->update(['open_to_guests' => true]);

        $canon = $this->getJson('/api/catalog')->assertOk()->json('canon');
        self::assertSame(['story-one'], array_column($canon, 'id'));
        self::assertArrayNotHasKey('preview', $canon[0]);
        self::assertCount(9, $this->getJson('/api/catalog/story-one')->json('levels'));
    }

    public function testNobodyElseOpensStories(): void
    {
        $this->publishOnly('story-new', 'New');
        $this->open('story-new', true)->assertStatus(401);

        // Not even its author, and with no owner named, nobody at all.
        $this->actingAs(new \Wob\Identity\Infrastructure\Laravel\Auth\SignedInUser($this->authorId));
        $this->open('story-new', true)->assertStatus(403);
        self::assertFalse($this->getJson('/api/catalog')->json('owner'));
        self::assertFalse((bool) DB::table('stories')->where('public_id', 'story-new')->value('open_to_guests'));
    }

    public function testOnlyAFinishedStoryIsOpened(): void
    {
        config(['wob.owners' => 'player@example.com']);
        $this->authorStory('story-raw', 'Raw');
        app(PublishReleaseHandler::class)(new PublishRelease($this->authorId, 'story-raw'));
        $this->signIn();

        $this->open('story-raw', true)->assertStatus(422);
        $this->open('story-nowhere', true)->assertStatus(404);
    }

    private function open(string $storyId, bool $open): \Illuminate\Testing\TestResponse
    {
        return $this->putJson("/api/catalog/{$storyId}/guests", ['open' => $open]);
    }

    private function share(Release $release, string $levelId): \Illuminate\Testing\TestResponse
    {
        return $this->postJson("/api/releases/{$release->id->value}/levels/{$levelId}/link");
    }

    private function signOutForGood(): void
    {
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
    }

    public function testAnEmptyCanonOffersAVisitorNothingRatherThanFailing(): void
    {
        $body = $this->getJson('/api/catalog')->assertOk()->json();

        self::assertSame([], $body['canon']);
        self::assertTrue($body['preview']);
    }

    // --- helpers ---------------------------------------------------------

    private function crown(string $storyId, string $title): void
    {
        $release = $this->publishOnly($storyId, $title);

        DB::table('stories')->where('public_id', $storyId)->update([
            'canonical_release_id' => $release->id->value,
            'canonical_since' => now(),
        ]);

        // Ordering has to be unambiguous, and two rows stamped in the same
        // millisecond would make "the first canonical story" a coin toss.
        sleep(0);
        DB::table('stories')->where('public_id', $storyId)->update([
            'canonical_since' => now()->addSeconds(DB::table('stories')->whereNotNull('canonical_since')->count()),
        ]);
    }

    private function publishOnly(string $storyId, string $title): Release
    {
        $this->authorStory($storyId, $title);

        $release = app(PublishReleaseHandler::class)(new PublishRelease($this->authorId, $storyId));
        $release->clearedByAuthor(now()->toDateTimeImmutable());
        app(ReleaseRepository::class)->save($release);

        return $release;
    }

    private function signIn(): void
    {
        $this->actingAs(
            new \Wob\Identity\Infrastructure\Laravel\Auth\SignedInUser($this->makeUser('player@example.com')),
        );
    }

    private function makeUser(string $email): string
    {
        $existing = DB::table('users')->where('email', $email)->value('id');

        if ($existing !== null) {
            return (string) $existing;
        }

        $id = Uuid::uuid4()->toString();
        DB::table('users')->insert([
            'id' => $id,
            'google_sub' => 'sub-' . md5($email),
            'email' => $email,
            'display_name' => 'Player',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function authorStory(string $storyId, string $title): void
    {
        $chapters = [];
        $levels = [];

        for ($c = 1; $c <= 3; $c++) {
            $nodes = [];

            for ($l = 1; $l <= 3; $l++) {
                $levelId = new LevelId("lvl-{$c}-{$l}");
                $levels[] = new Level(
                    $levelId,
                    "Level {$c}-{$l}",
                    new Dimensions(1600, 900),
                    new Gravity(0, 1800),
                    3,
                    [$this->entity("e{$c}{$l}")],
                );
                $nodes[] = new MapNode(new NodeId('nd-' . $levelId->value), $levelId, 10.0 * $l, 50.0);
            }

            $chapters[] = new Chapter(new ChapterId("ch-{$c}"), "Chapter {$c}", '#123', $nodes);
        }

        app(StoryRepository::class)->save(new Story(
            new StoryId($storyId),
            new OwnerId($this->authorId),
            $title,
            '#000',
            $chapters,
            $levels,
        ));
    }

    private function entity(string $id): EntityPlacement
    {
        $data = new \stdClass();
        $data->points = [[0, 780], [400, 780]];

        return new EntityPlacement($id, 'terrain', $data);
    }
}
