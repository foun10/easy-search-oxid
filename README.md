# EasySearch

[![CI b-7.x](https://img.shields.io/github/actions/workflow/status/foun10/easy-search-oxid/ci.yml?branch=b-7.x&label=CI%20b-7.x)](https://github.com/foun10/easy-search-oxid/actions/workflows/ci.yml?query=branch%3Ab-7.x)
[![CI b-6.x](https://img.shields.io/github/actions/workflow/status/foun10/easy-search-oxid/ci.yml?branch=b-6.x&label=CI%20b-6.x)](https://github.com/foun10/easy-search-oxid/actions/workflows/ci.yml?query=branch%3Ab-6.x)
[![Latest Release](https://img.shields.io/github/v/release/foun10/easy-search-oxid?sort=semver)](https://github.com/foun10/easy-search-oxid/releases)
[![PHP](https://img.shields.io/badge/PHP-%5E7.4%20%7C%7C%20%5E8.0-777BB4?logo=php&logoColor=white)](#compatibility)
[![OXID eShop](https://img.shields.io/badge/OXID%20eShop-6.2%20%E2%80%93%206.5-e30613)](#compatibility)
[![License](https://img.shields.io/badge/license-GPL--3.0--only-blue)](LICENSE)

> A product search for OXID eShop with typo tolerance, faceted filtering and suggest.
> The engine sits behind an interface, so whether a shop is answered by its own MySQL
> database or by a Meilisearch service is a setting, not a deployment.

---

## Compatibility

| Module version | Branch | OXID eShop | Template engine |
|---|---|---|---|
| 7.x | [`b-7.x`](https://github.com/foun10/easy-search-oxid/tree/b-7.x) | 7.0 – 7.5 | Twig |
| 6.x | [`b-6.x`](https://github.com/foun10/easy-search-oxid/tree/b-6.x) | 6.2 – 6.5 | Smarty |

The major version tracks the OXID line this module targets. This is the branch for OXID 6;
engines, indexer, typo correction and facet counting are the same as on `b-7.x`, only the
layer that talks to the shop differs.

### Tested combinations

Every row below is installed from scratch and exercised by the full test suite on every
push. This is not a statement of intent — if a combination is listed here, CI proves it.

<!-- ci-matrix:start -->

| OXID eShop | PHP |
|---|---|
| 6.2 | 7.4 |
| 6.3 | 7.4, 8.0 |
| 6.4 | 7.4, 8.0 |
| 6.5 | 7.4, 8.0, 8.1 |

<!-- ci-matrix:end -->

The test shops are Community Edition. The module keeps its index and its settings per subshop,
but Enterprise Edition and shops with several subshops have not been tested on this line.

## Features

- **Typo tolerance that knows your catalogue.** Corrections are drawn from a dictionary
  built out of your own indexed products, scored by Damerau-Levenshtein distance and
  Cologne phonetics, so a misspelling is corrected towards a word that actually returns
  results rather than towards a dictionary word that does not.
- **Faceted filtering that counts correctly.** Filtering is checked per variant, so a
  size 38 blouse never appears under "size 42" because a sibling variant matches — while
  the numbers beside each facet value are counted per product, which is what a shopper
  expects to see.
- **Suggest as you type**, combining term completions from the same dictionary with
  matching products and categories.
- **Synonym rules per shop and per language**, maintained in the backend and applied at
  query time, so a saved rule takes effect on the next search rather than after the next
  reindex.
- **Search reporting.** Searches per day or month, the most used terms, and — most
  usefully — the terms that found nothing, each with a button that opens the synonym
  screen with that term already filled in.
- **Two interchangeable engines.** MySQL/MariaDB needs nothing but the shop database;
  Meilisearch needs a service beside it. Both answer the same interface, and
  `foun10:easysearch:benchmark` runs the same queries through both, so the choice is made
  on numbers.

## Installation

```bash
composer require "foun10/easysearch:^6.0"
```

Keep the `^6.0`. Without it Composer may pick the 7.x line on a shop running PHP 8.1, and that
line does not run on OXID 6.

Then, from the shop root:

```bash
vendor/bin/oe-console oe:module:activate foun10EasySearch
vendor/bin/oe-eshop-db_migrate migrations:migrate foun10EasySearch
vendor/bin/oe-console foun10:easysearch:reindex
```

Until an index exists the module reports itself unavailable and the shop falls back to
its own search, so a half-installed module never takes the storefront down.

On **Wave and Flow** the storefront part appears by itself. Any other theme needs a few
lines — see [Storefront integration](#storefront-integration).

### Optional: Meilisearch

```bash
vendor/bin/oe-console foun10:easysearch:reindex --engine=meilisearch --shop-id=1
```

Then set `FOUN10EASYSEARCH_ENGINE` to `meilisearch` for that shop and clear the cache.
Both indexes can be kept current side by side, which is what the benchmark command
compares.

## Configuration

Per subshop, in the module configuration.

| Setting | Type | Default | Meaning |
|---|---|---|---|
| `FOUN10EASYSEARCH_ENGINE` | select | `mysql` | `mysql`, `meilisearch` or `null` |
| `FOUN10EASYSEARCH_MEILI_HOST` | str | – | Fallback only; `MEILI_HOST` from the environment wins |
| `FOUN10EASYSEARCH_MEILI_KEY` | password | – | Fallback only; `MEILI_MASTER_KEY` from the environment wins |
| `FOUN10EASYSEARCH_MEILI_PREFIX` | str | – | Index name prefix, default `foun10easysearch` |
| `FOUN10EASYSEARCH_MIN_TERM_LENGTH` | num | `2` | Shorter input is not searched |
| `FOUN10EASYSEARCH_LOG_ENABLED` | bool | `true` | Count search terms into `foun10easysearchlog` |
| `FOUN10EASYSEARCH_PARENT_ATTRIBUTES` | bool | `true` | Whether variants inherit the parent's attributes — see the note below |
| `FOUN10EASYSEARCH_CORRECTION_ENABLED` | bool | `true` | Typo tolerance on/off |
| `FOUN10EASYSEARCH_CORRECTION_AUTO_APPLY` | bool | `true` | Replace the term, or only offer "did you mean" |
| `FOUN10EASYSEARCH_CORRECTION_MAX_HITS` | num | `0` | Correct only at or below this hit count; `0` means only when nothing was found |
| `FOUN10EASYSEARCH_CORRECTION_MIN_FREQUENCY` | num | `2` | Never correct towards a term rarer than this |
| `FOUN10EASYSEARCH_SHOW_CORRECTION` | bool | `true` | Show the "showing results for …" notice |
| `FOUN10EASYSEARCH_FACET_VALUE_LIMIT` | num | `30` | Values rendered per facet |
| `FOUN10EASYSEARCH_SUGGEST_LIMIT_TERMS` | num | `6` | Terms in the suggest dropdown |
| `FOUN10EASYSEARCH_SUGGEST_LIMIT_PRODUCTS` | num | `6` | Products in the suggest dropdown |

**On `PARENT_ATTRIBUTES`:** this depends entirely on how your catalogue is maintained.
Where a parent carries only what all its variants share — material, care symbols —
inheriting is right. Where it carries the union of its variants' values, every variant
ends up claiming every size its siblings have and the size filter stops meaning anything.
Turn it off in that case.

## Admin screens

All screens live under **foun10 → Search** and are configured **per subshop**.

| Screen | What it does |
|---|---|
| Attributes | Drag attributes into the filter sidebar and into the searchable text; the order of the list is the order the sidebar renders. Per attribute: how the facet is displayed, and a customer-facing label per language. |
| Synonyms | Synonym rules, per shop and per language. |
| Index | Index status, and a browser-driven rebuild. |
| Reporting | Read-only: searches per day or month, the most used terms, and the terms that found nothing. |

The editorial screens write to their own tables rather than to module settings, so
`oe:module:apply-configuration` cannot overwrite what a merchant arranged.

The reindex button drives the rebuild from the browser in phases — `clear` → `index` →
`category` → `dictionary` — because a web request cannot hold a full catalogue rebuild
open. The cursor lives in the client, so the endpoint stays stateless and closing the tab
halfway through leaves nothing to clean up. **The batch size tunes itself:** the browser
times every tick and asks for the size that would land near four seconds, bounded to
50…2000 documents. A fixed number is wrong on one machine by definition — building a batch
costs about a second almost regardless of its size, so the right batch is however much
catalogue fits beside that fixed cost on the machine at hand.

Reporting covers one calendar period at a time — today, this month, this year — because a
merchant comparing this month against the last one cannot do that with a window that moves
under them every night. Its lists leave out what is not a search: injection payloads,
whole URLs, code fragments. That filter runs at both ends, so the writer never stores such
input and the screen drops whatever was stored before the filter existed. A toggle shows
them anyway, each with the reason it was sorted out.

## Commands

The module registers four console commands.

| Command | What it does |
|---|---|
| `foun10:easysearch:reindex` | Rebuilds the index. Scope with `--shop-id` / `--lang-id`, choose the target with `--engine`, or run the cheap parts alone with `--categories-only` / `--dictionary-only` |
| `foun10:easysearch:benchmark` | Runs the same searches through every configured engine and prints what they cost, optionally against a `--json` file from an earlier run |
| `foun10:easysearch:log` | Reports on what customers searched for, from the command line |
| `foun10:easysearch:doctor` | Reads the server and the index and says what to do about what it finds — see [Performance](#performance). `--strict` exits non-zero when something needs doing |

### Suggested cron

```cron
# category assignments move with every catalogue import - refresh them often
0 */4 * * *  cd /var/www/shop && vendor/bin/oe-console foun10:easysearch:reindex --categories-only

# full rebuild overnight
30 2 * * *   cd /var/www/shop && vendor/bin/oe-console foun10:easysearch:reindex
```

The benchmark takes its search terms from your own data — the last 90 days of the search
log, falling back to the catalogue dictionary. A benchmark against a hand-written list
only measures how the engines handle that list.

## How a request is answered

```
request  →  RequestQueryFactory  →  SearchQuery  →  SearchEngineInterface
                                                         ↓
                                        SearchResult (product IDs + facets)
                                                         ↓
                                     controller loads the articles and renders
```

The engine returns **IDs, not products.** The controller loads them through OXID, so
prices, pictures and links stay live instead of frozen at the last reindex.

Three pages are served this way, and they all filter identically:

| Page | Hooked at | Narrowed by |
|---|---|---|
| Search | `Search` model (`getSearchArticles`) | the search term |
| Category | `ArticleListController::_loadArticles()` | the category index, matched on the product group |
| Manufacturer | `ManufacturerListController::_loadArticles()` | the manufacturer column on the index row |

Each falls back to the shop's own listing when the engine cannot serve the scope, so an
unbuilt index degrades quietly instead of emptying the shop.

## Tables

Two kinds, and the difference matters.

**Index artifacts** are derived, disposable and rebuilt by the command. Only the MySQL
connector uses them; on Meilisearch the same information lives inside the documents. There
is one set per subshop, named `…_s1`, `…_s2` and so on, and they are **created by the
rebuild rather than by a migration** — a shop that has never been indexed simply has no
tables, which the engine reports as "not available".

| Table | One row per | Answers |
|---|---|---|
| `foun10easysearchindex` | variant, or article without variants | matching: fulltext, visibility, price, stock, manufacturer, sorting |
| `foun10easysearchindexattribute` | variant × facet value | filtering, checked per variant |
| `foun10easysearchindexattributegroup` | product × facet value | the counts beside the facet values |
| `foun10easysearchindexcategory` | product × category | which products a category listing shows |
| `foun10easysearchdictionary` | term | typo correction and suggest completions |

**Editorial tables** hold what a merchant maintains and are created by migration, because
losing one loses work: `foun10easysearchattribute`, `foun10easysearchattributetitle`,
`foun10easysearchsynonym` and `foun10easysearchlog`.

## Connectors

The shop-facing code talks to interfaces only. A different backend means implementing
these, and nothing else.

| Contract | Responsibility |
|---|---|
| `SearchEngineInterface` | `search()`, `suggest()`, `isAvailable()` — takes a `SearchQuery`, returns IDs and facets |
| `IndexWriterInterface` | `begin` / `write` / `commit` / `rollback`, plus `resume()` for the browser-driven rebuild, `delete()` for incremental updates, and `rebuildCategories()` |
| `IndexDocument` | Backend-neutral document; `toArray()` is already close to what a document store wants |

`DocumentProvider`, `Normalizer`, `SpellCorrector`, `SynonymExpander`, `FacetPresentation`
and `ArticleListFactory` are backend-neutral and meant to be reused as they are. Wiring
lives in `services.yaml`:

```yaml
foun10\EasySearch\Engine\SearchEngineInterface:
  alias: foun10\EasySearch\Engine\MySql\MySqlSearchEngine
  public: true
```

### MySQL / MariaDB

Matching is `MATCH … AGAINST` in boolean mode over the indexed text, with a separately
weighted boost column for title, brand, article number and search terms so exact title
matches stay on top. A full rebuild loads into shadow tables and swaps them in with one atomic
`RENAME TABLE`; fulltext indexes are dropped while bulk loading and added back before the
swap, which is roughly an order of magnitude faster than loading into a live index.

### Meilisearch

Needs a Meilisearch service reachable from the shop. Host and key come from the
environment (`MEILI_HOST`, `MEILI_MASTER_KEY`) with the module settings as a fallback, so
credentials do not have to live in the shop configuration.

Every rebuild, from the console or the admin, fills a second index and swaps it in when it is
complete, so the shop keeps its products until then. A rebuild in the admin is not published if
documents are missing or if it holds less than half of what is live; if the catalogue really
shrank that much, run `foun10:easysearch:reindex` on the console. Saved synonyms are sent to the
live index right away.

## Performance

On Meilisearch this section does not apply — the service holds its own index and answers
from memory. On the MySQL connector, search speed is decided by three server settings, and
none of them is a module setting. Two of the three need a database restart, so this is
worth checking before a launch rather than after.

**Do not guess at them — run the doctor.** It reads the settings, measures how much room
the index actually takes in your shop, runs one real search, and prints each finding with
the numbers behind it and the command to fix it.

```bash
vendor/bin/oe-console foun10:easysearch:doctor
```

```
foun10 EasySearch - server and index check
==========================================

Server
------

 -------------------------- -------- 
  setting                    value   
 -------------------------- -------- 
  version                    8.4.11  
  innodb_buffer_pool_size    128 MB  
  innodb_ft_min_token_size   3       
  max_allowed_packet         64 MB   
 -------------------------- -------- 

Index
-----

 ---------------------------------------- --------- ------------------ -------- 
  table                                    state     rows (estimated)   size    
 ---------------------------------------- --------- ------------------ -------- 
  foun10easysearchindex_s1                 present   338                368 KB  
  foun10easysearchindexattribute_s1        present   0                  64 KB   
  foun10easysearchindexattributegroup_s1   present   0                  48 KB   
  foun10easysearchindexcategory_s1         present   206                48 KB   
  foun10easysearchdictionary               present   302                80 KB   
 ---------------------------------------- --------- ------------------ -------- 

 Search tables together: 608 KB

Findings
--------

  [hint] Short terms cannot use the fulltext index
    innodb_ft_min_token_size is 3, so these words fall back to a LIKE scan: r8 (50), r9 (30), ox (20), hs (20), kk (10).
    The number in brackets is how often the catalogue uses the word.
    Set innodb_ft_min_token_size=2, restart, and rebuild the index.

  [ok] The InnoDB buffer pool has room for the index
    Pool 128 MB against 608 KB of search tables.
```

That is a demo shop, where everything fits. On a real catalogue the first finding tends to
read like this instead, and it is the one to act on:

```
  [problem] The InnoDB buffer pool is smaller than the search index needs
    Pool 128 MB against 412 MB of search tables, so facet queries read pages from disk.
    Set innodb_buffer_pool_size to at least 1 GB and restart the database.
    Measured on staging: the same search went from 10,368 ms to 236 ms on this change alone.
```

### The three settings

| Setting | Default | Why the search cares |
|---|---|---|
| `innodb_buffer_pool_size` | 128 MB | A facet query touches the whole index. If the index does not fit in the pool, every search reads pages from disk — this is the one that turns a fast search into a slow one. |
| `innodb_ft_min_token_size` | 3 | Words shorter than this are **not in the fulltext index at all**. A search for them falls back to a `LIKE` scan over the table. |
| `max_allowed_packet` | 4–64 MB | A rebuild writes up to 2,000 documents in one `INSERT`, roughly 3 MB. Too small and the rebuild fails rather than slows. |

**The buffer pool** is the one that matters. Aim for at least **twice** what the doctor
reports under "Search tables together" — the pool also holds `oxarticles`, `oxcategories`
and the SEO tables, so matching the search index alone is the floor, not the target. This
is not a marginal setting: on our own staging the same search went from **10,368 ms to
236 ms** on this change alone, with no other difference. The doctor reports it as a
*problem* when the pool is smaller than the index and as a *hint* when it is smaller than
twice the index.

```ini
# my.cnf — a dedicated database server can take ~70% of RAM
innodb_buffer_pool_size = 2G
```

**Short terms** matter only for some catalogues, which is why the doctor answers it from
your data rather than in general: it lists the shortest words your own catalogue actually
uses, with how often each occurs. Size codes (`XS`, `38`), two-letter brand abbreviations
and ERP short names are the usual case, and when one of those sits at the top of the list
it is likely also a frequent search. Lowering it needs a restart **and a rebuild**, because
the fulltext index has to be built again:

```ini
innodb_ft_min_token_size = 2
```

```bash
vendor/bin/oe-console foun10:easysearch:reindex
```

Note that InnoDB's stopword list is separate from the module's. MySQL ships a short English
one (`the`, `and`, `is`, …) and applies it to the fulltext index regardless of the shop's
language, so those words cannot be searched for on their own no matter what the module
does. Replace it with `innodb_ft_server_stopword_table` if that matters for your catalogue.

### If you cannot change any of this

Shared or managed hosting often does not let you. In that case the honest answer is that
the MySQL connector will be slow on a large catalogue and the module cannot fix it —
switch to Meilisearch, or keep the shop's own search. `--strict` makes the doctor exit
non-zero when something needs doing, which is enough to watch it from a monitoring job:

```bash
vendor/bin/oe-console foun10:easysearch:doctor --strict
```

## Storefront integration

**On Wave and Flow it integrates itself.** Activate the module, rebuild the index, and the
search page, every category and every manufacturer listing have a filter button, a filter
drawer, chips for the active filters and a suggest dropdown under the search box — without a
line changed in the theme. Child themes of either one inherit that.

It works through OXID's template blocks. Each block file renders
`[{$smarty.block.parent}]` too, so the theme's own output stays:

| Theme template | Block | What it adds |
|---|---|---|
| `page/search/search.tpl` | `search_header` | the correction line |
| `page/search/search.tpl` | `search_top_listlocator` | the chips |
| `page/search/search.tpl` | `search_results` | the drawer, and the chips when nothing was found |
| `page/list/list.tpl` | `page_list_upperlocator` | the chips |
| `page/list/list.tpl` | `page_list_listbody` | the drawer, and the chips when nothing was found |
| `widget/locator/attributes.tpl` | `widget_locator_attributes` | the filter button |
| `widget/header/search.tpl` | `dd_widget_header_search_form_inner` | the suggest dropdown |

OXID's own category filters (*Attributes → Assign Categories* in the admin) are left alone.
If you use both, a category shows both — remove the assignments there to keep only this one.

### Putting it on your own theme

**On a theme that is not based on Wave or Flow nothing appears, by design.** The blocks are
registered for those two only: a theme of its own may use the same block names around a
different layout, and would get markup built for somebody else's page.

Include the partials where they belong. None of them needs a parameter:

```smarty
[{* in the search form, next to the input *}]
[{include file="foun10_easysearch_suggest.tpl"}]

[{* search page and listings: above the products *}]
[{include file="foun10_easysearch_toolbar.tpl"}]
[{include file="foun10_easysearch_active_filters.tpl"}]

[{* once, anywhere on the same page *}]
[{include file="foun10_easysearch_panel.tpl"}]

[{* search page only, below the headline *}]
[{include file="foun10_easysearch_correction.tpl"}]
```

Put the chips outside any "are there results" condition. A filter combination that matches
nothing is exactly when a customer has to see and undo it.

| Template | What it renders |
|---|---|
| `foun10_easysearch_toolbar.tpl` | the button that opens the drawer, with a badge counting active filters |
| `foun10_easysearch_panel.tpl` | the drawer itself, plus the stylesheet and script it needs |
| `foun10_easysearch_facets.tpl` | the filter groups, included by the drawer |
| `foun10_easysearch_active_filters.tpl` | a removable chip per selected value |
| `foun10_easysearch_suggest.tpl` | the container of the suggest dropdown and its script; pass `inputId` if your search input is not `#searchParam` |
| `foun10_easysearch_correction.tpl` | the "showing results for …" line |

### Changing the markup or the look

**To replace a partial, put a file of the same name into your theme's `tpl/` directory.** OXID
looks in the theme first, so your copy wins and survives an update of this module.

**Smarty escapes nothing by itself.** Filter labels come from the catalogue, and the search
term from whoever typed it. Keep the `|escape:"html"` when you copy a partial.

To change only the look, restyle the `foun10-*` classes. `out/src/css/frontend.css` touches
nothing else and takes its colours from CSS variables where the theme has them.

The scripts need neither jQuery nor Bootstrap. The drawer opens for any element with
`data-foun10-panel-open="searchFacets"` and closes for `data-foun10-panel-close`, Escape and
a click beside it.

**A facet value inside the drawer is not a link, and should not become one.** The drawer
collects the selection and navigates exactly once, when the customer presses apply; a link per
value would be a second, competing navigation. The chips *are* links, because there one click
is the whole interaction, and they work without JavaScript.

If you write your own markup, keep the hooks `facets.js` works with. It also builds this
structure itself for values that were not in the server's markup:

| Selector | Meaning |
|---|---|
| `#searchFacets` | the drawer; `is-open` = visible |
| `.foun10-facets` | the container new groups are appended to |
| `.foun10-facet[data-facet-id]` | one filter group |
| `.foun10-facet__values` | where a group's values live |
| `[data-value]` | one value; `active` = selected, `hidden` = leads nowhere |
| `.foun10-facet__selected` | the per-group count badge |
| `.foun10-facets__apply-button` | the button carrying the total |

The storefront texts are in `translations/` in German and English.

## Development & Testing

```bash
# Unit tests (no shop required)
composer tests-unit

# Integration tests (require an installed, activated OXID eShop)
composer tests-integration
```

The CI runs these same commands against every supported OXID/PHP combination — see
[.github/workflows/ci.yml](.github/workflows/ci.yml).

## Honest opinion

We wrote this module for our own customer projects, so here is where we would reach for it and
where we would not.

**✅ Use it when**

- You want a search that copes with misspelt input without you teaching it every word.
- You do not want to depend on a third-party service. The MySQL connector runs on the
  database the shop already has.
- Your product attributes are maintained well enough to filter on. The facet sidebar is
  only as good as the attribute data behind it.

**❌ Do not use it when**

- You want more than a search - redirects for particular search terms, campaign landing
  pages, that kind of merchandising. This module answers queries; it does not route them.
- You want control over where individual products land in the result. Ranking is what the
  engine computes, not something you arrange per product.
- You cannot run Meilisearch and cannot tune the InnoDB buffer pool. On the MySQL
  connector with an undersized buffer pool the search is genuinely slow, and no setting in
  this module fixes that. [Performance](#performance) says which settings decide this and
  how `foun10:easysearch:doctor` measures them against your own index — check that before
  ruling the module in or out, because on a managed host you may not be allowed to change
  them.

## Deutsche Kurzbeschreibung

EasySearch ersetzt die Produktsuche von OXID eShop durch eine eigene Suche mit
Fehlertoleranz, Facetten-Filtern und Suggest. Gefiltert wird pro Variante, gezählt pro
Produkt — eine Bluse in Größe 38 taucht also nicht unter „Größe 42" auf, nur weil eine
Geschwister-Variante passt. Als Backend dient wahlweise die Shop-Datenbank (MySQL/MariaDB)
oder ein Meilisearch-Dienst; welches davon, ist eine Einstellung pro Subshop.
Dieser Branch ist für OXID eShop 6.2 – 6.5, `b-7.x` für 7.0 – 7.5.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

See [LICENSE](LICENSE).

## Like this module?

If it saves you time, a ⭐ on this repository genuinely makes our day — and helps other
OXID developers find it.

Found a bug or missing a feature? Open an
[issue](https://github.com/foun10/easy-search-oxid/issues) — we read them.

And if you need a hand with this module, or are wrestling with other OXID eShop
challenges, feel free to reach out. We have been building and running OXID shops for years
and are happy to help.

**Contact:** [foun10](https://github.com/foun10) — or — info@foun10.de
