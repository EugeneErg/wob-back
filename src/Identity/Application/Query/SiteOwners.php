<?php

declare(strict_types=1);

namespace Wob\Identity\Application\Query;

use Wob\Identity\Domain\Model\UserId;
use Wob\Identity\Domain\Repository\UserRepository;

/**
 * Who runs this site.
 *
 * Named in the server's settings rather than in the database: there is nobody
 * to grant the first role, and nothing reachable from a browser can hand one
 * out. Google has confirmed every address before an account exists, so holding
 * the address is proof enough.
 */
final readonly class SiteOwners
{
    /** @var list<string> */
    private array $emails;

    /** @param string $emails addresses separated by commas or spaces */
    public function __construct(private UserRepository $users, string $emails)
    {
        $this->emails = preg_split('/[\s,;]+/', mb_strtolower($emails), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    public function include(?string $userId): bool
    {
        if ($userId === null || $this->emails === []) {
            return false;
        }

        $user = $this->users->find(new UserId($userId));

        return $user !== null && in_array(mb_strtolower($user->email()->value), $this->emails, true);
    }
}
