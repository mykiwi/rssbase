<?php

declare(strict_types=1);

namespace App\Article\Content;

/**
 * The videos of an article: a player of YouTube or Vimeo stays, any other video becomes a link to it, which opens in a
 * new tab like the other links of the article.
 */
final class VideoPlayers
{
    /**
     * The address of a player that stays, by the pattern of the frame: YouTube without its cookies.
     */
    private const array PLAYERS = [
        '~^https?://(?:www\.)?youtube(?:-nocookie)?\.com/embed/([\w-]{6,20})~i' => 'https://www.youtube-nocookie.com/embed/%s',
        '~^https?://player\.vimeo\.com/video/(\d{1,15})~i' => 'https://player.vimeo.com/video/%s',
    ];

    public static function keepOrLink(ContentDom $content, string $linkText): void
    {
        foreach ($content->elements('iframe, video, embed, object') as $player) {
            $source = $player->getAttribute('src') ?? $player->querySelector('source[src]')?->getAttribute('src');
            $kept = 'IFRAME' === $player->tagName && null !== $source ? self::player($source) : null;

            if (null !== $kept) {
                $player->setAttribute('src', $kept);
                $player->setAttribute('allowfullscreen', value: '');

                continue;
            }

            if (null === $source) {
                $player->remove();

                continue;
            }

            $link = $content->create('a');
            $link->setAttribute('href', $source);
            $link->textContent = $linkText;
            $paragraph = $content->create('p');
            $paragraph->append($link);
            $player->replaceWith($paragraph);
        }
    }

    private static function player(string $source): ?string
    {
        foreach (self::PLAYERS as $pattern => $address) {
            $match = [];
            if (1 === preg_match($pattern, $source, $match)) {
                return \sprintf($address, $match[1]);
            }
        }

        return null;
    }
}
