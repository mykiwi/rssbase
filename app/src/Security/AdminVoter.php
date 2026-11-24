<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * The accounts that see the tools of the operator, such as the dashboard of the workers: those whose DID ADMIN_DIDS
 * lists. A DID, not a handle, which can pass to another account. The list is read at each request: a change takes
 * effect without a new login.
 *
 * @extends Voter<string, mixed>
 */
final class AdminVoter extends Voter
{
    public const string ADMIN = 'ADMIN';

    /**
     * @param list<string> $admins
     */
    public function __construct(
        #[Autowire(env: 'csv:ADMIN_DIDS')]
        private readonly array $admins,
    ) {}

    #[\Override]
    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ADMIN === $attribute;
    }

    #[\Override]
    protected function voteOnAttribute(
        string $attribute,
        mixed $subject,
        #[\SensitiveParameter]
        TokenInterface $token,
        ?Vote $vote = null,
    ): bool {
        $user = $token->getUser();

        return $user instanceof AtProtoUser && \in_array($user->did->value, $this->admins, strict: true);
    }
}
