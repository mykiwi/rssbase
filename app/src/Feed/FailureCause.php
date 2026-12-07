<?php

declare(strict_types=1);

namespace App\Feed;

/**
 * Why a reading of a feed failed without an answer of the server that says it, more precisely than its FeedFailure. A
 * closed list: the message of an error of the transport holds the address of the site, which the logs leave out
 * (App\Log\RedactSiteAddress). The status of an answer is the other cause of a failure (ReadingFailure).
 */
enum FailureCause: string
{
    case Timeout = 'timeout';
    case Dns = 'dns';
    case Refused = 'refused';
    case Reset = 'reset';
    case Tls = 'tls';
    case Blocked = 'blocked';
    case Redirects = 'redirects';
    case TooLarge = 'too_large';
    case NotAFeed = 'not_a_feed';
    case InvalidAddress = 'invalid_address';

    /** An error of the transport whose message names no known cause. */
    case Network = 'network';

    /**
     * The order counts: "Failed to connect … Connection timed out" is a timeout, "OpenSSL SSL_read: Connection reset by
     * peer" a reset.
     */
    private const array MESSAGES = [
        '^(host|ip) +is blocked' => self::Blocked,
        'timed out|timeout|max duration was reached' => self::Timeout,
        'resolve host' => self::Dns,
        'reset by peer|empty reply|returned nothing|transfer closed|not closed cleanly|recv failure|receiving data' =>
            self::Reset,
        'failed to connect|connect to|connection refused' => self::Refused,
        'ssl|certificate|tls' => self::Tls,
    ];

    /**
     * What names the site in a message: its address and its host in quotes, a host after the words of curl that
     * introduce one, and a name with a dot. The address of a site may hold the words of another cause.
     */
    private const array SITE = ['~"[^"]*"|\'[^\']*\'~', '~(host:|connect to|connection to) *\S+~i', '~\S+\.\S+~'];

    /**
     * The cause of an error of the transport, from the words of its message without the site: curl writes the error of
     * the connection (CurlResponse), the client its own time limits and the refusal of a private network
     * (NoPrivateNetworkHttpClient).
     */
    public static function ofTransport(string $message): self
    {
        $words = preg_replace(self::SITE, ['', '$1', ''], $message) ?? '';
        foreach (self::MESSAGES as $pattern => $cause) {
            if (1 === preg_match("~{$pattern}~i", $words)) {
                return $cause;
            }
        }

        return self::Network;
    }
}
