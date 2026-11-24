<?php

declare(strict_types=1);

namespace App\Tests\Fake;

/**
 * The sites and the feeds of the fake network, published as its other documents.
 */
final class FakeWeb
{
    public static function rssFeed(string $url, string $title, string $site = 'https://blog.fake.test/'): void
    {
        FakeAtProtoNetwork::publish(
            $url,
            \sprintf(
                '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>%s</title><link>%s</link>'
                . '<item><title>A post</title></item></channel></rss>',
                htmlspecialchars($title, \ENT_XML1),
                htmlspecialchars($site, \ENT_XML1),
            ),
            contentType: 'application/rss+xml',
        );
    }

    /**
     * An RSS feed and its items, in the order of the document. An item gives any of guid, link, title, pubDate,
     * author and description.
     *
     * @param list<array<string, string>> $items
     * @param array<string, string>       $headers
     */
    public static function feed(
        string $url,
        string $title,
        array $items,
        string $site = 'https://blog.fake.test/',
        array $headers = [],
    ): void {
        $xml = '';
        foreach ($items as $item) {
            $xml .= '<item>';
            foreach ($item as $element => $value) {
                $xml .= \sprintf('<%1$s>%2$s</%1$s>', $element, htmlspecialchars($value, \ENT_XML1));
            }
            $xml .= '</item>';
        }

        FakeAtProtoNetwork::publish(
            $url,
            \sprintf(
                '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>%s</title><link>%s</link>%s'
                . '</channel></rss>',
                htmlspecialchars($title, \ENT_XML1),
                htmlspecialchars($site, \ENT_XML1),
                $xml,
            ),
            contentType: 'application/rss+xml',
            headers: $headers,
        );
    }

    public static function atomFeed(string $url, string $title, string $site): void
    {
        FakeAtProtoNetwork::publish(
            $url,
            \sprintf(
                '<?xml version="1.0" encoding="UTF-8"?><feed xmlns="http://www.w3.org/2005/Atom"><title>%s</title>'
                . '<link rel="self" href="%s"/><link href="%s"/></feed>',
                htmlspecialchars($title, \ENT_XML1),
                htmlspecialchars($url, \ENT_XML1),
                htmlspecialchars($site, \ENT_XML1),
            ),
            contentType: 'application/atom+xml',
        );
    }

    /**
     * @param array<string, string> $feeds the address of each feed that the page announces, by title
     */
    public static function page(string $url, array $feeds = []): void
    {
        $links = '';
        foreach ($feeds as $title => $address) {
            $links .= \sprintf(
                '<link rel="alternate" type="application/rss+xml" title="%s" href="%s">',
                htmlspecialchars($title),
                htmlspecialchars($address),
            );
        }

        FakeAtProtoNetwork::publish(
            $url,
            "<!doctype html><html><head><title>A site</title>{$links}</head><body><p>Hello.</p></body></html>",
            contentType: 'text/html',
        );
    }

    public static function redirect(string $from, string $to, int $status = 301): void
    {
        FakeAtProtoNetwork::publish($from, body: '', status: $status, contentType: 'text/html', headers: [
            'location' => $to,
        ]);
    }
}
