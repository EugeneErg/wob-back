<?php

declare(strict_types=1);

namespace Wob\Tests\Feature;

use GuzzleHttp\Psr7\Response;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Ramsey\Uuid\Uuid;
use Wob\Identity\Infrastructure\Laravel\Auth\SignedInUser;
use Wob\Library\Domain\Model\Asset;
use Wob\Library\Domain\Model\Chapter;
use Wob\Library\Domain\Model\Level;
use Wob\Library\Domain\Model\Story;
use Wob\Library\Domain\Repository\AssetRepository;
use Wob\Library\Domain\Repository\StoryRepository;
use Wob\Library\Domain\ValueObject\AssetId;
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
use Wob\Publishing\Application\Job\VerifyPendingRuns;
use Wob\Publishing\Domain\Model\Release;
use Wob\Publishing\Domain\Repository\ReleaseRepository;
use Wob\Publishing\Domain\Service\RunVerifier;
use Wob\Tests\TestCase;

/**
 * From a submitted run to a settled one.
 *
 * The worker is replaced by something that writes down what it was sent. What it
 * makes of it is tested next to the physics, in the client; here it matters that
 * it is sent everything, and that its answer lands where it should.
 */
final class RunVerificationTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL_INPUT = [3, 0, 745.123, 720.456, 9, 2, 700, 690.5];

    private string $authorId;
    private Release $release;

    protected function setUp(): void
    {
        parent::setUp();

        config(['wob.verifier.endpoint' => 'http://worker/verify']);

        $this->authorId = $this->makeUser('author@example.com');
        $this->authorStory('story-1');

        $this->release = app(PublishReleaseHandler::class)(new PublishRelease($this->authorId, 'story-1'));
        $this->release->clearedByAuthor(now()->toDateTimeImmutable());
        app(ReleaseRepository::class)->save($this->release);

        $this->actingAs(new SignedInUser($this->authorId));
    }

    /** A pointer is hardly ever on a whole pixel, and a whole pixel is another run. */
    public function testFractionalInputArrivesAtTheWorkerUntouched(): void
    {
        $this->submitLevel()->assertStatus(201);
        $sent = $this->settle(['ok' => true, 'ticks' => 900]);

        self::assertSame(self::LEVEL_INPUT, $sent[0]['input']);
        self::assertSame('lvl-1', $sent[0]['level']['id']);
        self::assertSame([11, 22], $sent[0]['checks']);
        self::assertTrue($this->board('level', 'lvl-1')[0]['verified']);
    }

    public function testTheAssetsALevelNamesTravelWithIt(): void
    {
        $this->submitLevel()->assertStatus(201);
        $sent = $this->settle(['ok' => true, 'ticks' => 900]);

        self::assertSame(['ast-ball'], array_column($sent[0]['assets'], 'id'));
        self::assertNotEmpty($sent[0]['assets'][0]['entities']);
    }

    public function testAChapterRunKeepsItsVisitsAndIsSettled(): void
    {
        $this->submitChain('chapter', 'ch-1')->assertStatus(201);
        $sent = $this->settle(['ok' => true, 'ticks' => 500])[0];

        self::assertSame('chapter', $sent['scope']);
        self::assertSame('ch-1', $sent['target']);
        self::assertSame([200, 300], array_column($sent['segments'], 'ticks'));
        self::assertSame(['nd-lvl-1', 'nd-lvl-2'], array_column($sent['segments'], 'nodeId'));
        self::assertSame(self::LEVEL_INPUT, $sent['segments'][0]['input']);
        self::assertSame(['lvl-1', 'lvl-2'], array_column($sent['levels'], 'id'));
        self::assertSame('nd-lvl-1', $sent['story']['chapters'][0]['nodes'][0]['id']);

        self::assertSame(500, $this->board('chapter', 'ch-1')[0]['ticks']);
        self::assertTrue($this->board('chapter', 'ch-1')[0]['verified']);
    }

    public function testAStoryRunIsSettledToo(): void
    {
        $this->submitChain('story', null)->assertStatus(201);
        $this->settle(['ok' => true, 'ticks' => 500]);

        self::assertTrue($this->board('story', null)[0]['verified']);
    }

    public function testARunThatCannotBeReplayedIsRefusedAtOnce(): void
    {
        $this->submitChain('chapter', 'ch-1', ['segments' => []])->assertStatus(422);
        $this->submitChain('chapter', 'ch-1', ['ticks' => 499])->assertStatus(422);
        $this->submitLevel(['input' => [1, 2, 3]])->assertStatus(422);
        $this->submitLevel(['input' => [1, 0, 'x', 3]])->assertStatus(422);
        $this->submitLevel(['input' => [5, 0, 1, 1, 4, 2, 1, 1]])->assertStatus(422);

        self::assertSame(0, DB::table('speedrun_records')->count());
    }

    public function testARefusedRunLeavesTheBoardButNotTheTable(): void
    {
        $this->submitLevel()->assertStatus(201);
        $this->settle(['ok' => false, 'reason' => 'diverged', 'ticks' => 1080]);

        // Not even on the runner's own board: it has been answered, not pending.
        self::assertSame([], $this->board('level', 'lvl-1'));

        $row = DB::table('speedrun_records')->sole();
        self::assertSame('diverged', $row->rejected_reason);
        self::assertNotNull($row->rejected_at);

        // Answered once is enough.
        self::assertSame([], $this->settle(['ok' => true, 'ticks' => 900]));
        self::assertSame(0, DB::table('awards')->where('code', 'first-run')->count());
    }

    /** One run nobody can check must not keep the rest from being checked. */
    public function testAnUnansweredRunGoesToTheBackOfTheQueue(): void
    {
        $this->submitLevel(['ticks' => 900])->assertStatus(201);
        $this->travel(1)->minutes();
        $this->submitLevel(['ticks' => 800])->assertStatus(201);

        $first = $this->settle(['ok' => false, 'undecided' => true, 'reason' => 'engine-unavailable'], batch: 1);
        $second = $this->settle(['ok' => true, 'ticks' => 800], batch: 1);

        self::assertSame(900, $first[0]['ticks']);
        self::assertSame(800, $second[0]['ticks']);
        self::assertSame(1, DB::table('speedrun_records')->whereNull('verified_at')->whereNull('rejected_at')->count());
    }

    public function testCheckingIsScheduled(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(static fn (Event $e): bool => str_contains((string) $e->command, 'wob:verify-runs'));

        self::assertNotNull($event);
        self::assertTrue($event->filtersPass($this->app));

        config(['wob.verifier.endpoint' => '']);
        self::assertFalse($event->filtersPass($this->app));
    }

    // --- helpers ---------------------------------------------------------

    /** @param array<string, mixed> $over */
    private function submitLevel(array $over = [])
    {
        return $this->postJson("/api/releases/{$this->release->id->value}/records", [
            'scope' => 'level',
            'target' => 'lvl-1',
            'category' => 'any',
            'ticks' => 900,
            'seed' => 7,
            'rulesVersion' => '7',
            'input' => self::LEVEL_INPUT,
            'checks' => [11, 22],
            ...$over,
        ]);
    }

    /** @param array<string, mixed> $over */
    private function submitChain(string $scope, ?string $target, array $over = [])
    {
        $visit = static fn (string $level, int $ticks): array => [
            'levelId' => $level,
            'nodeId' => "nd-{$level}",
            'seed' => 7,
            'ticks' => $ticks,
            'finished' => true,
            'input' => self::LEVEL_INPUT,
            'checks' => [],
        ];

        return $this->postJson("/api/releases/{$this->release->id->value}/records", [
            'scope' => $scope,
            'target' => $target,
            'category' => 'any',
            'ticks' => 500,
            'seed' => 7,
            'rulesVersion' => '7',
            'input' => [],
            'segments' => [$visit('lvl-1', 200), $visit('lvl-2', 300)],
            ...$over,
        ]);
    }

    /**
     * Run the check with a worker that always gives this answer.
     *
     * @param array<string, mixed> $answer
     *
     * @return list<array<string, mixed>> what the worker was sent
     */
    private function settle(array $answer, int $batch = 50): array
    {
        $worker = new class ($answer) implements ClientInterface {
            /** @var list<array<string, mixed>> */
            public array $sent = [];

            /** @param array<string, mixed> $answer */
            public function __construct(private array $answer)
            {
            }

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->sent[] = json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR);

                return new Response(200, [], json_encode($this->answer, JSON_THROW_ON_ERROR));
            }
        };

        $this->app->instance(ClientInterface::class, $worker);
        $this->app->forgetInstance(RunVerifier::class);
        $this->app->make(VerifyPendingRuns::class)($batch);

        return $worker->sent;
    }

    /** @return list<array<string, mixed>> */
    private function board(string $scope, ?string $target): array
    {
        $query = http_build_query(array_filter(['scope' => $scope, 'target' => $target, 'category' => 'any']));

        return $this->getJson("/api/releases/{$this->release->id->value}/records?{$query}")->assertOk()->json('board');
    }

    private function makeUser(string $email): string
    {
        $id = Uuid::uuid4()->toString();
        DB::table('users')->insert([
            'id' => $id,
            'google_sub' => 'sub-' . md5($email),
            'email' => $email,
            'display_name' => explode('@', $email)[0],
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function authorStory(string $storyId): void
    {
        app(AssetRepository::class)->save(new Asset(
            new AssetId('ast-ball'),
            new OwnerId($this->authorId),
            'Ball',
            [new EntityPlacement('a1', 'terrain', new \stdClass())],
        ));

        $levels = [];
        $nodes = [];

        for ($l = 1; $l <= 3; $l++) {
            $id = new LevelId("lvl-{$l}");
            $data = new \stdClass();
            $data->points = [[0, 780], [400, 780]];

            $levels[] = new Level(
                $id,
                "Level {$l}",
                new Dimensions(1600, 900),
                new Gravity(0, 1800),
                3,
                $l === 1
                    ? [new EntityPlacement('e1', 'terrain', $data, asset: 'ast-ball')]
                    : [new EntityPlacement("e{$l}", 'terrain', $data)],
            );
            $nodes[] = new MapNode(new NodeId('nd-' . $id->value), $id, 10.0 * $l, 50.0);
        }

        app(StoryRepository::class)->save(new Story(
            new StoryId($storyId),
            new OwnerId($this->authorId),
            'A story',
            '#000',
            [new Chapter(new ChapterId('ch-1'), 'Chapter', '#123', $nodes)],
            $levels,
        ));
    }
}
