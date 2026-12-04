<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\AtProto\Identity\Did;
use App\Subscription\Import\Imports;
use App\Subscription\Import\ImportState;
use App\Tests\Fake\FakeAtProtoNetwork;
use App\Tests\Fake\FakeWeb;
use App\Tests\Integration\ResetsTheReading;
use App\Tests\ResetsRateLimiters;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * What the review and its validation refuse, so that no feed is published that the user did not choose to publish.
 */
final class ImportSafetyTest extends WebTestCase
{
    use ResetsRateLimiters;
    use ResetsTheReading;
    use WritesTheImport;

    private const string LETTER = 'https://letter.fake.test/feed?token=s3cr3t';
    private const string OPEN = 'https://open.fake.test/feed.xml';

    protected function setUp(): void
    {
        FakeAtProtoNetwork::reset();
        self::resetRateLimiters();
        $this->client = static::createClient();
        self::resetTheReading();
        FakeWeb::rssFeed(self::LETTER, title: 'Letter');
        FakeWeb::rssFeed(self::OPEN, title: 'Open');
    }

    public function testAReviewReplacedInAnotherTabIsNotStarted(): void
    {
        $this->signIn();
        $this->importOpml('<outline text="Letter" xmlUrl="' . self::LETTER . '"/>');
        $form = $this->client->getCrawler()->selectButton('Import these feeds')->form();
        $field = $form['choice[' . self::lineIdOf($this->client->getCrawler()->html()) . ']'];
        static::assertInstanceOf(ChoiceFormField::class, $field);
        $field->select('private');
        $this->importOpml(self::outlines());

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="import-review-error"]', text: 'The review changed');
        static::assertSame(
            ImportState::Review,
            self::imports()->stateOf(Did::fromString(FakeAtProtoNetwork::ALICE_DID)),
        );
    }

    public function testAValidationWithoutAChoiceForEveryLineIsRefused(): void
    {
        $this->signIn();
        $crawler = $this->importOpml(self::outlines());
        $form = $crawler->selectButton('Import these feeds')->form();
        $values = $form->getPhpValues();
        $choices = \is_array($values['choice'] ?? null) ? $values['choice'] : [];
        array_pop($choices);

        $this->client->request('POST', uri: $form->getUri(), parameters: ['choice' => $choices] + $values);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="import-review-error"]', text: 'The review changed');
        static::assertSame(
            ImportState::Review,
            self::imports()->stateOf(Did::fromString(FakeAtProtoNetwork::ALICE_DID)),
        );
    }

    public function testAFileOfMoreThanTenThousandNewFeedsIsRefused(): void
    {
        $this->signIn();

        $this->importOpml(implode('', array_map(
            static fn(int $feed): string => "<outline xmlUrl=\"https://many.fake.test/{$feed}\"/>",
            range(start: 1, end: 10_001),
        )));

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="import-error"]', text: '10,000');
    }

    public function testAFileLargerThanTheServerTakesSaysSo(): void
    {
        $this->signIn();

        // PHP empties the whole request beyond post_max_size, token of the form included.
        $this->client->request('POST', uri: '/subscriptions/import', server: ['CONTENT_LENGTH' => '9000000']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[data-test="import-error"]', text: 'This file is too large');
    }

    private static function outlines(): string
    {
        return (
            '<outline text="Letter" xmlUrl="' . self::LETTER . '"/><outline text="Open" xmlUrl="' . self::OPEN . '"/>'
        );
    }

    private static function lineIdOf(string $html): string
    {
        $match = [];
        static::assertSame(1, preg_match('/name="choice\[(\d+)\]"/', $html, $match));

        return $match[1];
    }

    private static function imports(): Imports
    {
        $imports = self::getContainer()->get(Imports::class);
        static::assertInstanceOf(Imports::class, $imports);

        return $imports;
    }
}
