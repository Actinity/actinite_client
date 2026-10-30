# Database client tests

Run from the package root:

```sh
vendor/bin/phpunit
```

Tests use Orchestra Testbench, SQLite in memory with foreign keys enabled, and
Laravel's array cache. Database-mode tests reject all Redis calls. API-mode tests
use an in-memory Redis list double for cache invalidation; no Redis server or
authoring endpoint is needed.
CSV command tests use a fresh temporary resources directory and remove it afterward.

## Fixtures

`database/seeders/content.json` is loaded by `Database\seeders\DatabaseSeeder`.
Nodes and their content/publication rows are inserted first, then graph relations.
Definitions are node metadata and do not require a separate definition registry.

| Database ID | Public base-62 ID | Reference | Publication |
| --- | --- | --- | --- |
| 10 | A | conference.2025 | en_GB, fr_FR |
| 62 | 10 | conference.2026 | en_GB, fr_FR |
| 63 | 11 | speaker.ada | en_GB, fr_FR |
| 64 | 12 | speaker.grace | en_GB, fr_FR |
| 65 | 13 | null | en_GB, fr_FR |
| 66 | 14 | speaker.english | en_GB |
| 67 | 15 | speaker.unpublished | none |

The 2026 conference relates to speakers in an intentionally different insertion
order from `r_order`. Ada and Grace relate to an organisation. Unpublished nodes
include translated content to demonstrate that content alone does not grant visibility.
The organisation links back to its members, forming cycles for traversal tests.
The conference description includes Unicode, quotes, commas, a backslash and newlines.

## Behaviour covered

- `byId()` uses base-62 IDs; `byRef()` uses references.
- Both lookups and related nodes require publication in the requested locale.
- Content is read only for the exact locale. The authoring system applies fallback
  before exporting; missing fields remain null here.
- Relations preserve `r_order` and omit unpublished targets.
- Root, outgoing and incoming queries, relationship predicates and eager loading
  require publication in the client's locale, including intermediate nodes.
- Lazy builders support exact definition sets, text predicates, stable ordering,
  independent terminal operations and explicit cloning for query branches.
- Relationship filters produce unique roots and never replace complete relationship
  property results. Eager loading batches reads and handles finite cyclic paths.
- Explicit accessors handle metadata/field/relationship name collisions. Invalid
  slugs, paths and query arguments are rejected. Content field slugs cannot be `id`
  or start with an underscore. Nodes are read-only and serialize to flat JSON with
  `id`, `_definition`, `_ref`, `_relations` and content fields together.
- `_relations` is null or an object of ordered, locale-published target ID arrays.
  Numeric names remain object keys; serialization never loads related objects or
  changes with relationship filtering or preloading.
- Database queries do not share cached graph state. API-mode direct lookups and
  response-cache invalidation are tested with HTTP fakes.
- Dump/load preserves all four content tables, including nullable references,
  multilingual text and the string `"0"`. Only node primary keys are preserved;
  primary keys for content, locales and relations can be regenerated.
- Load replaces existing data. Empty tables and datasets larger than the command
  chunk sizes are covered.
- `act:clear-cache` skips Redis and cache invalidation outside API mode, including
  when the mode is unset. Database-mode loads complete without Redis.

Empty strings are invalid content and are not included in the fixtures. Empty CSV
cells represent null values for nullable columns. The legacy `query()` path has
been removed. Remote fetching and fluent API-mode queries are outside this suite.
