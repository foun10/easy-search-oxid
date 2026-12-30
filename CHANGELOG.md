# Changelog

All notable changes to this module are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the module uses
[semantic versioning](https://semver.org/spec/v2.0.0.html).

The major version tracks the OXID line this module targets, not a generation of the module:
`6.x` on the `b-6.x` branch is for OXID 6, `7.x` on `b-7.x` for OXID 7.

## [6.1.0] - 2026-12-30

### Added

- **The "Search terms" of a product are searched**, as in the shop's own search. They count as much
  as the title, and a variant is also found by the terms of its parent. They are not used for
  suggestions or typo correction, because misspellings are often entered there on purpose.
  **Run `foun10:easysearch:reindex` once after the update.**

### Fixed

- **Umlauts and accents in searches and synonyms on Meilisearch.** The index holds "gruen", but
  searches and synonym rules were sent as typed. Searching for "grün" found nothing, and a rule
  with "Bälle" never matched. MySQL was not affected.

## [6.0.3] - 2026-12-30

The number follows 7.0.3 of the OXID 7 line, which has the same fix. There is no 6.0.2.

### Fixed

- **Words in product descriptions were lost.** `<li>Hood</li><li>Pocket</li>` was indexed as the
  single word "HoodPocket", so neither was found, and entities such as `&uuml;` were not decoded.
  Affects MySQL and Meilisearch. **Run `foun10:easysearch:reindex` once after the update.**

## [6.0.1] - 2026-12-30

Fixes for shops that run on Meilisearch.

### Fixed

- **A rebuild no longer empties the shop.** A rebuild in the admin, and one on the console for a
  single shop or language, deleted the live index first. Until it was full again the search had
  no products, or not all of them. Now a second index is filled and swapped in when it is
  complete. The admin refuses to publish an index with missing documents, or with less than half
  of what is live.
- **Every rebuild after the first ended with an error**, because the module tried to create an
  index that already existed.
- **One failed connection no longer ends a rebuild.** Requests are repeated where that is safe, and
  share one connection. A customer's search is still tried only once, and now gives up after five
  seconds instead of 120.
- **The index page shows the state of the index on Meilisearch.** It counted the MySQL tables and
  showed "0, never built". When Meilisearch does not answer, it says so.
- **Suggestions no longer stay empty** in a shop that never built the MySQL index. The dictionary is
  read from Meilisearch there.
- **Saved synonyms work right away**, as the page says. They waited for the next rebuild.

## [6.0.0] - 2026-12-29

First release for OXID 6.2 – 6.5, with the features of 7.0.0 for OXID 7: search with typo tolerance,
facet filters on search, category and manufacturer pages, suggest, synonyms, search report,
and MySQL or Meilisearch as the engine.

### Different from the OXID 7 line

- PHP 7.4 is the floor.
- Admin and storefront templates are Smarty. The storefront part joins Wave and Flow through
  template blocks; other themes include the partials themselves.
- The filter drawer is the module's own and needs neither Bootstrap nor jQuery.
- The admin screens are available in English as well as German.

### Fixed

- **Rebuilding one language no longer drops the others.** All languages of a shop share one set
  of index tables and a rebuild swaps the whole set, so a rebuild in the admin, which runs one
  language at a time, left only the last one in the index. The other languages silently went
  back to the shop's own search. `foun10:easysearch:reindex --lang-id` was affected too.
  On the OXID 7 line this is fixed in 7.0.1.
- **Meilisearch: a shop without synonym rules could not build its index.** The empty rule list was
  sent as `[]` where the service requires `{}`, and it refused the settings. On the OXID 7 line this is fixed in 7.0.1.

The changes of the OXID 7 line are in the
[changelog on `b-7.x`](https://github.com/foun10/easy-search-oxid/blob/b-7.x/CHANGELOG.md).
