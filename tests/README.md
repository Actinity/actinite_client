# Database client tests

Run from the package root:

```sh
vendor/bin/phpunit
```

Tests use Orchestra Testbench, SQLite in memory with foreign keys enabled, and
Laravel's array cache. Redis list operations used for cache invalidation are
backed by an in-memory test double; no Redis server or authoring endpoint is needed.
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
The conference description includes Unicode, quotes, commas, a backslash and newlines.

## Behaviour covered

- `byId()` uses base-62 IDs; `byRef()` uses references.
- Both lookups and related nodes require publication in the requested locale.
- Content is read only for the exact locale. The authoring system applies fallback
  before exporting; missing fields remain null here.
- Relations preserve `r_order` and omit unpublished targets.
- Cache entries are isolated by locale and identify the same database node
  consistently across both lookup methods.
- Dump/load preserves all four content tables, including nullable references,
  multilingual text and the string `"0"`. Only node primary keys are preserved;
  primary keys for content, locales and relations can be regenerated.
- Load replaces existing data and invalidates cached reads. Empty tables and
  datasets larger than the command chunk sizes are covered.

Empty strings are invalid content and are not included in the fixtures. Empty CSV
cells represent null values for nullable columns. These tests do not cover the
legacy `query()` path, API mode or remote fetching.
