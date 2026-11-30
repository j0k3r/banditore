# Internal RSS writer

Originally from [marcw/rss-writer](https://github.com/marcw/rss-writer).
Banditore previously used the `j0k3r/rss-writer` fork, which only added Symfony 6+
compatibility. This copy comes from that fork's `fix/symfony-6` branch, commit
`83bdbba6907596fdd6a7473b3b5dbfe4c8cc7fc8` (the version previously locked by
Banditore).

This is a Banditore-specific subset, not a general-purpose RSS library. It retains
only the channel and item fields used by `App\Rss\Generator`, Atom `self`/`hub`
links, and the streaming HTTP response. Feedly metadata remains in `App\Webfeeds`.
Unused RSS features (categories, cloud, images, enclosures, sources, item
extensions and other optional metadata) and unused Atom attributes are omitted.

The namespace is now `App\Rss\Writer`; PHP types and formatting are adapted to
Banditore. The original XML serialization and streaming behavior for Banditore's
feeds are preserved. The original MIT copyright and license are in `LICENSE`.

`tests/Rss/fixtures/*.xml` were captured **before** internalization using the
original fork, with the production writer order and indentation. Only the
clock-dependent copyright year and empty-feed build date were fixed.
`WriterCompatibilityTest` compares both in-memory and streamed output byte for
byte against these fixtures, using the application's configured writer.

Do not regenerate these fixtures simply to make a test pass: changes affect
existing feed subscribers, especially item GUIDs.
