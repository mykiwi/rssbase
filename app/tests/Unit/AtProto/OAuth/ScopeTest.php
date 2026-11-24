<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\OAuth;

use App\AtProto\OAuth\Scope;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ScopeTest extends TestCase
{
    private const string REQUESTED = 'atproto repo?collection=io.rssbase.feed.subscription&collection=io.rssbase.feed.hidden';

    #[TestWith(['atproto repo?collection=io.rssbase.feed.subscription&collection=io.rssbase.feed.hidden'])]
    #[TestWith(['atproto repo?collection=io.rssbase.feed.hidden&collection=io.rssbase.feed.subscription'])]
    #[TestWith(['atproto repo:io.rssbase.feed.subscription repo:io.rssbase.feed.hidden'])]
    #[TestWith([
        'atproto repo?collection=io.rssbase.feed.subscription&collection=io.rssbase.feed.hidden&action=create repo?collection=io.rssbase.feed.subscription&collection=io.rssbase.feed.hidden&action=update&action=delete',
    ])]
    #[TestWith([
        'atproto repo:io%2Erssbase.feed.subscription repo?collection=io.rssbase.feed%2Ehidden',
    ])]
    #[TestWith(['atproto repo:*'])]
    #[TestWith(['atproto repo?collection=*'])]
    #[TestWith(['atproto transition:generic'])]
    public function testAGrantOfEveryRequestedWriteAllowsWriting(string $granted): void
    {
        static::assertTrue(new Scope($granted)->grantsWritesOf(new Scope(self::REQUESTED)));
    }

    #[TestWith(['atproto'])]
    #[TestWith(['atproto repo:io.rssbase.feed.subscription'])]
    #[TestWith([
        'atproto repo?collection=io.rssbase.feed.subscription&collection=io.rssbase.feed.hidden&action=create',
    ])]
    #[TestWith(['atproto repo:*?action=create&action=update'])]
    #[TestWith(['atproto repo:io.rssbase.feed.subscription?collection=io.rssbase.feed.hidden'])]
    #[TestWith(['atproto repo:io.rssbase.* repo:io.rssbase.feed.hidden'])]
    #[TestWith(['atproto transition:chat.bsky'])]
    public function testAGrantOfLessThanRequestedAllowsNoWrite(string $granted): void
    {
        static::assertFalse(new Scope($granted)->grantsWritesOf(new Scope(self::REQUESTED)));
    }

    public function testAGrantAllowsNoWriteWhenNoneIsRequested(): void
    {
        static::assertFalse(new Scope('atproto repo:*')->grantsWritesOf(new Scope('atproto')));
    }
}
