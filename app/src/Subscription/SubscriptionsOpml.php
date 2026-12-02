<?php

declare(strict_types=1);

namespace App\Subscription;

/**
 * The subscriptions as an OPML 2.0 document, which other readers import.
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

        foreach ($subscriptions as $subscription) {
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

        $writer->endElement();
        $writer->endElement();
        $writer->endDocument();

        return $writer->outputMemory();
    }
}
