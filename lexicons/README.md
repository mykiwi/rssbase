# RssBase lexicons

RssBase stores the data of a reader in the AT Protocol repository of each account, so that another reader can read and
write the same data. This directory holds the public contract of that data: the [Lexicon](https://atproto.com/specs/lexicon)
schemas, and the rules that a schema cannot express.

| NSID | Record | Visibility |
|---|---|---|
| [`io.rssbase.feed.subscription`](io/rssbase/feed/subscription.json) | A feed that the account follows | Public |

## `io.rssbase.feed.subscription`

One record per feed that the account follows. Subscribing creates the record, unsubscribing deletes it.

| Field | Required | Content |
|---|---|---|
| `feedUrl` | yes | The address of the RSS or Atom feed, after its redirections. 2048 bytes at most. |
| `siteUrl` | no | The address of the website that the feed announces. 2048 bytes at most. |
| `title` | no | The title of the feed when the account subscribed to it. 512 graphemes at most. Without it, a reader shows `feedUrl`. |
| `createdAt` | yes | When the account subscribed to the feed. A reader lists the subscriptions by this date, the newest first. |

### Identity of a feed

Two addresses name the same feed when their normalized forms are equal. The normalized form of an `http` or `https`
address is the address with:

1. the scheme and the `://` removed;
2. the host in lowercase;
3. the port removed when it is the default port of the scheme (80 for `http`, 443 for `https`);
4. the fragment removed;
5. the slashes at the end of the path removed;
6. the query kept as it is, after a `?`.

`https://Example.com:443/feed.xml/#top` and `http://example.com/feed.xml` have the same normalized form,
`example.com/feed.xml`. `https://example.com/feed.xml?format=atom` is another feed.

An address that holds credentials (`https://user:password@example.com/feed`) is not a valid `feedUrl`: the record is
public.

### Key of a record

The key of a record is the SHA-256 digest of the normalized form of `feedUrl`, in UTF-8, encoded in base32 (the
[RFC 4648](https://www.rfc-editor.org/rfc/rfc4648#section-6) alphabet, in lowercase, without padding). It is 52
characters long.

| Normalized form | Key |
|---|---|
| `example.com/feed.xml` | `oeplh4fmdjgeugnqnhkdvr247dwrajxg4k5jt6rbyf3egvjho2qq` |
| `example.com/blog/feed?format=atom` | `2lx2qrj2wwsj2umavs2j2s45ablepsixepl2wwrfa2mfy2yijnjq` |

The key makes a second subscription to the same feed fail when it is written, from any device. A reader must not rely on
it: a client that does not follow this rule may write a record with another key. A reader removes the duplicates by the
normalized form of `feedUrl`, and keeps the oldest `createdAt`.

### Compatibility with Skyreader

The fields have the names of the fields of `app.skyreader.feed.subscription`. When an account that has no
`io.rssbase.feed.subscription` record signs in to RssBase, RssBase copies its Skyreader subscriptions to RSS or Atom
feeds into this collection, with their Skyreader title and date. RssBase never writes the records of Skyreader.

## Versioning

A schema never changes in a way that breaks an existing reader or writer: a breaking change gets a new NSID. Adding an
optional field is not a breaking change.
