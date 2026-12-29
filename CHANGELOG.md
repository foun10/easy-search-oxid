# Changelog

All notable changes to this module are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the module uses
[semantic versioning](https://semver.org/spec/v2.0.0.html).

The major version tracks the OXID line this module targets, not a generation of the module:
`6.x` on the `b-6.x` branch is for OXID 6, `7.x` on `b-7.x` for OXID 7.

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
