<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * The subscriptions as an OPML 2.0 document, which other readers import. A subscription without a category is an
 * outline of the body; one with categories shows in the folder of each, as the readers that keep one folder per feed
 * can import it.
 *
 * @see https://opml.org/spec2.opml
 */
final class SubscriptionsOpml
{
    /**
     * @param list<Subscription> $subscriptions
     */
    public static function of(array $subscriptions, string $title, \DateTimeImmutable $now): string
    {
        $writer = new \XMLWriter();
        $writer->openMemory();
        $writer->setIndent(true);
        $writer->startDocument(version: '1.0', encoding: 'UTF-8');
        $writer->startElement('opml');
        $writer->writeAttribute('version', value: '2.0');
        $writer->startElement('head');
        $writer->writeElement('title', $title);
        $writer->writeElement('dateCreated', $now->format(\DATE_RFC822));
        $writer->endElement();
        $writer->startElement('body');

        $uncategorized = array_filter(
            $subscriptions,
            static fn(Subscription $subscription): bool => [] === $subscription->categories->names(),
        );
        foreach ($uncategorized as $subscription) {
            self::feed($writer, $subscription);
        }

        foreach (CategorySpellings::of($subscriptions) as $folded => $name) {
            $writer->startElement('outline');
            $writer->writeAttribute('text', $name);
            $writer->writeAttribute('title', $name);
            $inFolder = array_filter($subscriptions, static fn(Subscription $subscription): bool => \in_array(
                (string) $folded,
                $subscription->categories->folded(),
                strict: true,
            ));
            foreach ($inFolder as $subscription) {
                self::feed($writer, $subscription);
            }

            $writer->endElement();
        }

        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }

    private static function feed(\XMLWriter $writer, Subscription $subscription): void
    {
        $writer->startElement('outline');
        $writer->writeAttribute('type', value: 'rss');
        $writer->writeAttribute('text', $subscription->displayTitle());
        $writer->writeAttribute('title', $subscription->displayTitle());
        $writer->writeAttribute('xmlUrl', $subscription->feed->value);
        if (null !== $subscription->siteUrl) {
            $writer->writeAttribute('htmlUrl', $subscription->siteUrl);
        }

        $writer->endElement();
    }
}
