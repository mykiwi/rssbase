<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\OAuth;

use App\AtProto\OAuth\Scope;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ScopeTest extends TestCase
{
    private const string REQUESTED = 'atproto repo:io.rssbase.feed.subscription';

    #[TestWith(['atproto repo:io.rssbase.feed.subscription'])]
    #[TestWith(['atproto repo?collection=io.rssbase.feed.subscription'])]
    #[TestWith(['atproto repo?collection=io.rssbase.feed.other&collection=io.rssbase.feed.subscription'])]
    #[TestWith([
        'atproto repo:io.rssbase.feed.subscription?action=create repo:io.rssbase.feed.subscription?action=update&action=delete',
    ])]
    #[TestWith(['atproto repo:io%2Erssbase.feed.subscription'])]
    #[TestWith(['atproto repo:*'])]
    #[TestWith(['atproto repo?collection=*'])]
    #[TestWith(['atproto transition:generic'])]
    public function testAGrantOfEveryRequestedWriteAllowsWriting(string $granted): void
    {
        static::assertTrue(new Scope($granted)->grantsWritesOf(new Scope(self::REQUESTED)));
    }

    #[TestWith(['atproto'])]
    #[TestWith(['atproto repo:io.rssbase.feed.other'])]
    #[TestWith(['atproto repo:io.rssbase.feed.subscription?action=create'])]
    #[TestWith(['atproto repo:*?action=create&action=update'])]
    #[TestWith(['atproto repo:io.rssbase.feed.subscription?collection=io.rssbase.feed.subscription'])]
    #[TestWith(['atproto repo:io.rssbase.*'])]
    #[TestWith(['atproto transition:chat.bsky'])]
    public function testAGrantOfLessThanRequestedAllowsNoWrite(string $granted): void
    {
        static::assertFalse(new Scope($granted)->grantsWritesOf(new Scope(self::REQUESTED)));
    }

    #[TestWith(['atproto repo:io.example.a repo:io.example.b', true])]
    #[TestWith(['atproto repo:io.example.a', false])]
    public function testARequestOfSeveralCollectionsNeedsEachOfThem(string $granted, bool $grantsWrites): void
    {
        static::assertSame(
            $grantsWrites,
            new Scope($granted)->grantsWritesOf(
                new Scope('atproto repo?collection=io.example.a&collection=io.example.b'),
            ),
        );
    }

    public function testAGrantAllowsNoWriteWhenNoneIsRequested(): void
    {
        static::assertFalse(new Scope('atproto repo:*')->grantsWritesOf(new Scope('atproto')));
    }
}
