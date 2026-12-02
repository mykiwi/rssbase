<?php

declare(strict_types=1);

namespace App\AtProto\Space;

use App\AtProto\Deadline;
use App\AtProto\Identity\Exception\ProviderUnreachable;
use App\AtProto\Repo\Record;
use App\AtProto\Repo\Write;
use App\AtProto\Space\Exception\SpaceRefused;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\NativeClock;

/**
 * Reads and writes the records of an account in one of its spaces, on its PDS, with the tokens of the account. An
 * account that reads its own repository in a space needs neither a credential of the space nor a MAC: those serve an
 * application that syncs the repositories of other accounts.
 *
 * @see https://github.com/bluesky-social/proposals/tree/main/0016-permissioned-data#read-access
 */
final readonly class SpaceClient
{
    public const int MAX_WRITES = 200;

    private const int PAGE_SIZE = 100;

    /**
     * A PDS could give cursors without end: the reading stops after 10,000 records.
     */
    private const int MAX_PAGES = 100;

    /**
     * Seconds for all the pages of a list, as for the repository (App\AtProto\Repo\RepoClient).
     */
    private const float MAX_LISTING_DURATION = 20.0;

    private const string APPLY_WRITES = 'com.atproto.space.applyWrites';

    private const string PERSONAL_POLICY = 'com.atproto.personalspace.policy';

    public function __construct(
        private AuthorizedXrpc $xrpc,
        private ClockInterface $clock = new NativeClock(),
    ) {}

    /**
     * A space that does not exist yet holds no record.
     *
     * @return list<Record> the records of the collection in the repository of the account, following the cursors
     *
     * @throws SpaceRefused
     * @throws ProviderUnreachable
     */
    public function listRecords(PdsAccess $access, SpaceRef $space, string $collection): array
    {
        $records = [];
        $cursor = null;
        $pages = 0;
        $deadline = Deadline::in(self::MAX_LISTING_DURATION, $this->clock);

        do {
            $left = $deadline->left();
            if ($left <= 0) {
                throw new ProviderUnreachable(\sprintf('"%s" took too long to list a space.', $access->pds));
            }

            $answer = $this->xrpc->send($access, XrpcCall::query(
                nsid: 'com.atproto.space.listRecords',
                parameters: [
                    'space' => (string) $space,
                    'repo' => $access->tokens->did->value,
                    'collection' => $collection,
                    'limit' => self::PAGE_SIZE,
                    'cursor' => $cursor,
                ],
                maxDuration: $left,
            ));

            if ('SpaceNotFound' === $answer->error()) {
                return [];
            }

            $page = SpaceAnswer::bodyOf($answer, $access);
            $listed = $page->objects('records');
            foreach ($listed as $listedRecord) {
                $record = Record::fromSpaceAnswer($listedRecord, $collection);
                if (null !== $record) {
                    $records[] = $record;
                }
            }

            $cursor = $page->string('cursor');
        } while (null !== $cursor && [] !== $listed && ++$pages < self::MAX_PAGES);

        return $records;
    }

    /**
     * @throws SpaceRefused
     * @throws ProviderUnreachable
     */
    public function hasRecord(PdsAccess $access, SpaceRef $space, string $collection, string $key): bool
    {
        $answer = $this->xrpc->send($access, XrpcCall::query(nsid: 'com.atproto.space.getRecord', parameters: [
            'space' => (string) $space,
            'repo' => $access->tokens->did->value,
            'collection' => $collection,
            'rkey' => $key,
        ]));

        if (\in_array($answer->error(), ['RecordNotFound', 'SpaceNotFound'], strict: true)) {
            return false;
        }

        SpaceAnswer::bodyOf($answer, $access);

        return true;
    }

    /**
     * Applies the writes in one commit, in the repository of the account. The first write in a personal space of the
     * account creates the space.
     *
     * @param non-empty-list<Write> $writes at most MAX_WRITES
     *
     * @throws SpaceRefused
     * @throws ProviderUnreachable
     */
    public function applyWrites(PdsAccess $access, SpaceRef $space, array $writes): void
    {
        if (\count($writes) > self::MAX_WRITES) {
            throw new \LogicException(\sprintf('A PDS applies %d writes at once at most.', self::MAX_WRITES));
        }

        $call = XrpcCall::procedure(nsid: self::APPLY_WRITES, body: [
            'space' => (string) $space,
            'repo' => $access->tokens->did->value,
            'writes' => array_map(static fn(Write $write): array => $write->operation(self::APPLY_WRITES), $writes),
        ]);
        $answer = $this->xrpc->send($access, $call);

        if ('SpaceNotFound' === $answer->error() && $space->authority->equals($access->tokens->did)) {
            $this->createPersonal($access, $space);
            $answer = $this->xrpc->send($access, $call);
        }

        SpaceAnswer::bodyOf($answer, $access);
    }

    /**
     * @throws SpaceRefused
     * @throws ProviderUnreachable
     */
    private function createPersonal(PdsAccess $access, SpaceRef $space): void
    {
        $answer = $this->xrpc->send($access, XrpcCall::procedure(nsid: 'com.atproto.space.createSpace', body: [
            'spaceType' => $space->type,
            'skey' => $space->key,
            'policy' => ['$type' => self::PERSONAL_POLICY],
        ]));

        // Another request of the account may have created it in the meantime.
        if ('SpaceAlreadyExists' !== $answer->error()) {
            SpaceAnswer::bodyOf($answer, $access);
        }
    }
}
