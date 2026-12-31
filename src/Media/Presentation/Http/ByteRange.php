<?php

declare(strict_types=1);

namespace Wob\Media\Presentation\Http;

/** One piece of a file, as asked for in a Range header. */
final readonly class ByteRange
{
    private function __construct(public int $from, public int $to)
    {
    }

    /**
     * Null means "send the whole file": nothing was asked for, or it was asked
     * for in a way this does not read — several pieces at once, another unit.
     * The standard allows that answer. False means the piece lies past the end.
     */
    public static function from(?string $header, int $size): self|false|null
    {
        if ($header === null || preg_match('/^bytes=(\d*)-(\d*)$/', trim($header), $m) !== 1) {
            return null;
        }

        [, $first, $last] = $m;

        if ($first === '' && $last === '') {
            return null;
        }

        if ($first === '') {
            // "The last N bytes".
            return (int) $last === 0 || $size === 0 ? false : new self(max(0, $size - (int) $last), $size - 1);
        }

        $from = (int) $first;
        $to = $last === '' ? $size - 1 : min((int) $last, $size - 1);

        if ($last !== '' && (int) $last < $from) {
            return null;
        }

        return $from >= $size ? false : new self($from, $to);
    }

    public function length(): int
    {
        return $this->to - $this->from + 1;
    }

    public function header(int $size): string
    {
        return "bytes {$this->from}-{$this->to}/{$size}";
    }
}
