<?php

namespace lexicon;

use Castor\Attribute\AsTask;

use function Castor\context;
use function Castor\http_client;
use function Castor\io;

/**
 * Publishes the schemas of lexicons/ as com.atproto.lexicon.schema records, keyed by their NSID, in the AT Protocol
 * account of RssBase. Another reader finds that account through the DNS record of the authority of a NSID:
 * _lexicon.feed.rssbase.io for io.rssbase.feed.*. The account and its app password are created by hand.
 *
 * @see https://atproto.com/specs/lexicon#lexicon-publication-and-resolution
 */
#[AsTask(description: 'Publishes the schemas of lexicons/ in the AT Protocol account of RssBase, and prints the DNS records they need')]
function publish(): void
{
    $env = \settings('RSSBASE_LEXICON_HANDLE', 'RSSBASE_LEXICON_APP_PASSWORD');
    $did = resolve_handle($env['RSSBASE_LEXICON_HANDLE']);
    $pds = pds_of($did);
    $session = http_client()->request('POST', "{$pds}/xrpc/com.atproto.server.createSession", [
        'json' => ['identifier' => $did, 'password' => $env['RSSBASE_LEXICON_APP_PASSWORD']],
    ])->toArray();

    $authorities = [];
    foreach (schemas() as $schema) {
        // getContent() waits for the answer and fails on an error status.
        http_client()->request('POST', "{$pds}/xrpc/com.atproto.repo.putRecord", [
            'headers' => ['Authorization' => "Bearer {$session['accessJwt']}"],
            'json' => [
                'repo' => $did,
                'collection' => 'com.atproto.lexicon.schema',
                'rkey' => $schema['id'],
                'record' => ['$type' => 'com.atproto.lexicon.schema', ...$schema],
            ],
        ])->getContent();
        io()->writeln("Published {$schema['id']}: {$pds}/xrpc/com.atproto.repo.getRecord?repo={$did}&collection=com.atproto.lexicon.schema&rkey={$schema['id']}");

        // io.rssbase.feed.subscription: the authority is feed.rssbase.io.
        $authorities[implode('.', array_reverse(\array_slice(explode('.', $schema['id']), 0, -1)))] = true;
    }

    foreach (array_keys($authorities) as $authority) {
        $name = substr("_lexicon.{$authority}", 0, -\strlen('.rssbase.io'));
        io()->note([
            "_lexicon.{$authority} must be a TXT record of \"did={$did}\". With a Cloudflare token limited to the zone:",
            "CF_API_TOKEN=... flarectl dns create --zone rssbase.io --name {$name} --type TXT --content \"did={$did}\"",
        ]);
    }
}

/**
 * @return list<array{id: string}&array<string, mixed>>
 */
function schemas(): array
{
    $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(context()['root_dir'] . '/lexicons', \FilesystemIterator::SKIP_DOTS));
    $schemas = [];
    foreach ($files as $file) {
        if ('json' === $file->getExtension()) {
            $schemas[] = json_decode(file_get_contents($file->getPathname()), associative: true, flags: \JSON_THROW_ON_ERROR);
        }
    }

    return $schemas;
}

/**
 * The DID of a handle: its DNS record, or else its well-known address.
 *
 * @see https://atproto.com/specs/handle#handle-resolution
 */
function resolve_handle(string $handle): string
{
    foreach (dns_get_record("_atproto.{$handle}", \DNS_TXT) ?: [] as $record) {
        if (str_starts_with($record['txt'] ?? '', 'did=')) {
            return substr($record['txt'], \strlen('did='));
        }
    }

    return trim(http_client()->request('GET', "https://{$handle}/.well-known/atproto-did")->getContent());
}

/**
 * The PDS that the DID document declares.
 */
function pds_of(string $did): string
{
    $document = str_starts_with($did, 'did:web:')
        ? 'https://' . substr($did, \strlen('did:web:')) . '/.well-known/did.json'
        : "https://plc.directory/{$did}";

    foreach (http_client()->request('GET', $document)->toArray()['service'] ?? [] as $service) {
        if (str_ends_with($service['id'] ?? '', '#atproto_pds')) {
            return rtrim($service['serviceEndpoint'], '/');
        }
    }

    throw new \RuntimeException("The document of {$did} declares no PDS.");
}
