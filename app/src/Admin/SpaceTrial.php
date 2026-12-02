<?php

declare(strict_types=1);

namespace App\Admin;

use App\AtProto\Identity\Exception\AccountNotFound;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Write;
use App\AtProto\Space\Exception\SpaceRefused;
use App\AtProto\Space\PdsAccess;
use App\AtProto\Space\SpaceClient;
use App\AtProto\Space\SpaceRef;
use App\Security\AuthorizationFlow;
use App\Security\PdsNonce;
use App\Subscription\AccountPds;
use App\Subscription\Library;
use App\Subscription\Subscription;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

/**
 * A round trip in the library of the signed-in account, with the tokens of its session: list, write, read, delete. The
 * record has no feed address, so that no list of subscriptions ever shows it, even when a step stops half way.
 */
final readonly class SpaceTrial
{
    private const string KEY = 'space-trial';
    private const string COLLECTION = Subscription::COLLECTION;

    public function __construct(
        private AuthorizationFlow $flow,
        private AccountPds $accountPds,
        private SpaceClient $spaces,
    ) {}

    /**
     * @return array<string, string> the outcome of each step that ran, by step: "ok", "no", or why it failed
     */
    public function run(SessionInterface $session): array
    {
        $tokens = $this->flow->tokens($session);
        if (null === $tokens) {
            return [SpaceTrialStep::List->value => 'The session holds no tokens.'];
        }

        $outcomes = [];

        try {
            $access = new PdsAccess($this->accountPds->of($tokens->did), $tokens, PdsNonce::of($session));
            $this->roundTrip($access, Library::of($tokens->did), $outcomes);
            PdsNonce::keep($session, $access->nonce);
        } catch (AccountNotFound|ProviderUnreachable|SpaceRefused $exception) {
            $failed = array_find(
                SpaceTrialStep::cases(),
                static fn(SpaceTrialStep $step): bool => !\array_key_exists($step->value, $outcomes),
            );
            $outcomes[$failed->value ?? SpaceTrialStep::Gone->value] = $exception->getMessage();
        }

        return $outcomes;
    }

    /**
     * @param array<string, string> $outcomes the outcome of each step, written as the step ends
     *
     * @throws ProviderUnreachable
     * @throws SpaceRefused
     */
    private function roundTrip(PdsAccess $access, SpaceRef $space, array &$outcomes): void
    {
        $outcomes[SpaceTrialStep::List->value] = (string) \count($this->spaces->listRecords(
            $access,
            $space,
            self::COLLECTION,
        ));

        if ($this->spaces->hasRecord($access, $space, self::COLLECTION, self::KEY)) {
            $this->spaces->applyWrites($access, $space, [Write::delete(self::COLLECTION, self::KEY)]);
        }

        $this->spaces->applyWrites($access, $space, [Write::create(self::COLLECTION, self::KEY, [
            'createdAt' => new \DateTimeImmutable()->format(\DATE_RFC3339_EXTENDED),
        ])]);
        $outcomes[SpaceTrialStep::Write->value] = 'ok';
        $outcomes[SpaceTrialStep::Read->value] = $this->spaces->hasRecord($access, $space, self::COLLECTION, self::KEY)
            ? 'ok'
            : 'no';

        $this->spaces->applyWrites($access, $space, [Write::delete(self::COLLECTION, self::KEY)]);
        $outcomes[SpaceTrialStep::Delete->value] = 'ok';
        $outcomes[SpaceTrialStep::Gone->value] = $this->spaces->hasRecord($access, $space, self::COLLECTION, self::KEY)
            ? 'no'
            : 'ok';
    }
}
