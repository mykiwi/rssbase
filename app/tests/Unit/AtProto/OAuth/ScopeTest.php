<?php

declare(strict_types=1);

namespace App\Tests\Unit\AtProto\OAuth;

use App\AtProto\Identity\Did;
use App\AtProto\OAuth\Scope;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ScopeTest extends TestCase
{
    private const string REQUESTED = 'atproto repo:io.rssbase.feed.subscription';

    private const string ALICE = 'did:plc:alice234567abcdefghijklm';

    private const string SPACE = 'space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription&action=read_self&action=create&action=update&action=delete&manage=create';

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

    #[TestWith([self::SPACE])]
    #[TestWith([
        'space:io.rssbase.feed.library?authority=did:plc:alice234567abcdefghijklm&collection=io.rssbase.feed.subscription&action=read_self&action=create&action=update&action=delete&manage=create',
    ])]
    #[TestWith(['space:io.rssbase.feed.library?collection=*&manage=create'])]
    #[TestWith(['space:*?authority=*&collection=*&manage=create&manage=update'])]
    #[TestWith([
        'space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription&action=read&action=create&action=update&action=delete space:io.rssbase.feed.library?action=read_self&manage=create',
    ])]
    public function testAGrantOfTheRequestedSpaceAllowsItsUse(string $granted): void
    {
        static::assertTrue(new Scope("atproto {$granted}")->grantsSpacesOf(
            new Scope(self::REQUESTED . ' ' . self::SPACE),
            Did::fromString(self::ALICE),
        ));
    }

    #[TestWith(['atproto'])]
    #[TestWith(['atproto transition:generic'])]
    #[TestWith(['atproto repo:*'])]
    #[TestWith([
        'atproto space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription&action=read_self&action=create&action=delete',
    ])]
    #[TestWith([
        'atproto space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription&action=read_self&action=create&action=delete&manage=create',
    ])]
    #[TestWith([
        'atproto space:io.rssbase.feed.library?collection=io.rssbase.feed.other&action=read_self&action=create&action=delete&manage=create',
    ])]
    #[TestWith([
        'atproto space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription&action=read_self&action=create&manage=create',
    ])]
    #[TestWith(['atproto space:io.rssbase.feed.library?manage=create'])]
    #[TestWith([
        'atproto space:io.rssbase.feed.library?authority=did:plc:other234567abcdefghijklm&collection=*&manage=create',
    ])]
    #[TestWith(['atproto space:io.rssbase.feed.other?collection=*&manage=create'])]
    #[TestWith(['atproto space:io.rssbase.feed.library?skey=other&collection=*&manage=create'])]
    public function testAGrantOfLessThanTheRequestedSpaceDoesNotAllowIt(string $granted): void
    {
        static::assertFalse(new Scope($granted)->grantsSpacesOf(
            new Scope(self::REQUESTED . ' ' . self::SPACE),
            Did::fromString(self::ALICE),
        ));
    }

    public function testAScopeThatAsksForNoSpaceIsNeverGrantedOne(): void
    {
        static::assertFalse(new Scope('atproto space:*?authority=*&collection=*')->grantsSpacesOf(
            new Scope(self::REQUESTED),
            Did::fromString(self::ALICE),
        ));
    }

    public function testTheScopeWithoutSpacesKeepsTheOtherPermissions(): void
    {
        $scope = new Scope(self::REQUESTED . ' ' . self::SPACE);

        static::assertTrue($scope->asksForSpaces());
        static::assertSame(self::REQUESTED, $scope->withoutSpaces()->value);
        static::assertFalse($scope->withoutSpaces()->asksForSpaces());
    }
}
