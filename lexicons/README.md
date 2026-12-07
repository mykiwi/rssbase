# RssBase lexicons

RssBase stores the data of a reader in the AT Protocol repository of each account, or in its personal space for the data
that is not public, so that another reader can read and write the same data. This directory holds the public contract of
that data: the [Lexicon](https://atproto.com/specs/lexicon) schemas, and the rules that a schema cannot express.

| NSID | Type | Content |
|---|---|---|
| [`io.rssbase.feed.subscription`](io/rssbase/feed/subscription.json) | Record | A feed that the account follows: public in the repository, private in the space |
| [`io.rssbase.feed.library`](io/rssbase/feed/library.json) | Space | The private data of the account |

## `io.rssbase.feed.subscription`

One record per feed that the account follows. Subscribing creates the record, unsubscribing deletes it. Changing the
title or the categories updates the record. Changing the address of the feed changes the key of the record: a reader
writes the record of the new address, then deletes the record of the old one.

| Field | Required | Content |
|---|---|---|
| `feedUrl` | yes | The address of the RSS or Atom feed, after its permanent redirections (301 and 308), in the form that the [URL Standard](https://url.spec.whatwg.org/) serializes. 2048 bytes at most. |
| `siteUrl` | no | The address of the website that the feed announces, absent when the feed announces none. 2048 bytes at most. |
| `title` | no | The title of the feed when the account subscribed to it, on one line. 512 graphemes and 5120 bytes at most, cut between two graphemes. Without it, a reader shows `feedUrl`. |
| `customTitle` | no | The title that the account chose for the feed, with the limits of `title`. A reader shows `customTitle`, then `title`, then `feedUrl`. |
| `tags` | no | The categories of the subscription: 10 names at most, each on one line, without spaces around it, 64 graphemes and 640 bytes at most. A reader orders them by their folded form (below). |
| `createdAt` | yes | When the account subscribed to the feed. A reader lists the subscriptions by this date, the newest first. |

A temporary redirection (302, 303, 307) does not change `feedUrl`: the address before it is kept, since the address
after it may not last.

`feedUrl` is serialized as the URL Standard does, whatever its source: an address that the user typed, a link found in
a page, or the record of another reader. Its host is in ASCII (`https://bücher.example/feed` is
`https://xn--bcher-kva.example/feed`), its path and query are percent-encoded, and its path has no dot segments.

Two names of `tags` are one category when their forms are equal after the [NFC normalization](https://unicode.org/reports/tr15/)
and the [Unicode case folding](https://www.unicode.org/reports/tr44/#CaseFolding.txt): `Sport` and `sport`, `École` and
`école`. A reader shows one spelling for each category, and a name that the account already uses, whatever its case,
takes that spelling: RssBase writes the one of the oldest subscription that has the category.

A reader that writes a record again keeps the fields that it does not know: another client wrote them. A reader that
makes a private subscription public leaves them out of the public record: they were private, and the reader cannot
show what they say before it publishes them.

### Identity of a feed

Two addresses name the same feed when their normalized forms are equal. The normalized form of an `http` or `https`
address is the address, serialized as the URL Standard does, with:

1. the scheme and the `://` removed;
2. the host in lowercase;
3. the port removed when it is the default port of the scheme (80 for `http`, 443 for `https`);
4. the fragment removed;
5. the slashes at the end of the path removed;
6. the query kept as it is, after a `?`.

`https://Example.com:443/feed.xml/#top` and `http://example.com/feed.xml` have the same normalized form,
`example.com/feed.xml`. `https://example.com/feed.xml?format=atom` is another feed.

An address that holds credentials (`https://user:password@example.com/feed`) is not a valid `feedUrl`: the record is
public, or private but not encrypted. An address that holds a secret in its path or its query is valid: a reader writes
it in the space only.

### Key of a record

The key of a record is the SHA-256 digest of the normalized form of `feedUrl`, in UTF-8, encoded in base32 (the
[RFC 4648](https://www.rfc-editor.org/rfc/rfc4648#section-6) alphabet, in lowercase, without padding). It is 52
characters long.

| Normalized form | Key |
|---|---|
| `example.com/feed.xml` | `oeplh4fmdjgeugnqnhkdvr247dwrajxg4k5jt6rbyf3egvjho2qq` |
| `example.com/blog/feed?format=atom` | `2lx2qrj2wwsj2umavs2j2s45ablepsixepl2wwrfa2mfy2yijnjq` |
| `xn--bcher-kva.example/feed` | `z566a3i77kcu56w3iisvv7qj4d5lbiw3vhsujgrn5r4tkas5sw2q` |

The key makes a second subscription to the same feed fail when it is written, from any device. A reader must not rely on
it: a client that does not follow this rule may write a record with another key. A reader removes the duplicates by the
normalized form of `feedUrl`, and keeps the oldest `createdAt`.

### Compatibility with Skyreader

The fields have the names of the fields of `app.skyreader.feed.subscription`, `customTitle` and `tags` included.
RssBase neither reads nor writes the records of Skyreader.

## `io.rssbase.feed.library`

The [space](https://atproto.com/guides/spaces) of the private data of a reader: one per account, with the key `self`,
under the authority of the account, with the policy `com.atproto.personalspace.policy`. Its address is
`at:space/<did>/io.rssbase.feed.library/self`. Only the account, and the applications that it authorizes, read it.
A space controls access: it does not encrypt. The PDS of the account and the authorized applications read its records.

A private subscription is an `io.rssbase.feed.subscription` record of this space, with the fields, the identity and the
key of a public one. A feed is followed once, in the repository or in the space:

- A reader that makes a subscription private writes the record in the space, then deletes the record of the repository.
  To make it public, it writes the record in the repository, then deletes the record of the space. It never deletes
  one copy before the other one exists.
- A reader that finds a feed in both shows it once, as private. A reader that may write the repository deletes the
  public record: the user wanted the feed private, or a change of visibility stopped half way.

A reader asks for the space with the OAuth permission
`space:io.rssbase.feed.library?collection=io.rssbase.feed.subscription`, and with `manage=create` to create the space
at the first private subscription.

## Versioning

A schema never changes in a way that breaks an existing reader or writer: a breaking change gets a new NSID. Adding an
optional field is not a breaking change.
