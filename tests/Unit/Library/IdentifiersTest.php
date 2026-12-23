<?php

declare(strict_types=1);

namespace Wob\Tests\Unit\Library;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Wob\Library\Domain\ValueObject\ContentHash;
use Wob\Library\Domain\ValueObject\EntityPlacement;
use Wob\Library\Domain\ValueObject\LevelId;
use Wob\Library\Domain\ValueObject\OwnerId;
use Wob\Shared\Domain\Exception\InvariantViolation;

/**
 * An identifier is exactly its characters. Without the D modifier `$` also
 * matches before a final line break, so "level-1\n" was a valid id that was
 * not equal to "level-1".
 */
final class IdentifiersTest extends TestCase
{
    /**
     * @param callable(string): object $make
     */
    #[DataProvider('identifiers')]
    public function testALineBreakAtTheEndIsRefused(callable $make, string $value): void
    {
        $make($value);

        $this->expectException(InvariantViolation::class);
        $make($value . "\n");
    }

    /**
     * @return iterable<string, array{callable(string): object, string}>
     */
    public static function identifiers(): iterable
    {
        yield "client id" => [static fn (string $value): object => new LevelId($value), "level-1"];
        yield "owner id" => [static fn (string $value): object => new OwnerId($value), "3f2504e0-4f89-41d3-9a0c-0305e82c3301"];
        yield "content hash" => [static fn (string $value): object => new ContentHash($value), "0a1b2c3d"];
        yield "entity type" => [static fn (string $value): object => new EntityPlacement("1", $value, new stdClass()), "ball"];
    }
}
