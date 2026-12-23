<?php

declare(strict_types=1);

namespace Wob\Publishing\Domain\ValueObject;

/**
 * What stands in the address of a shared level.
 *
 * Having the code is the whole permission, so it is random and long enough not
 * to be walked. The letters and digits that get mistaken for one another are
 * left out: these are read aloud and typed in from a phone.
 */
final readonly class LinkCode
{
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';
    private const LENGTH = 12;

    private function __construct(public string $value)
    {
    }

    public static function next(): self
    {
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return new self($code);
    }

    /** Null rather than an exception: a mistyped address is simply not a link. */
    public static function tryFrom(string $raw): ?self
    {
        return preg_match('/^[a-z0-9]{1,16}$/D', $raw) === 1 ? new self($raw) : null;
    }
}
