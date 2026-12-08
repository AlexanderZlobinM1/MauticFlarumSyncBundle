# MauticFlarumSyncBundle

Mautic plugin for a one-way, resumable synchronization of Flarum users into
Mautic contacts. The v1 architecture keeps the API and mapping layers open for
a future Mautic → Flarum direction, but does not implement reverse writes.

Author and maintainer: Alexander Zlobin
License: GPL-3.0-or-later

## Requirements and installation

- Mautic 6.x or 7.x and the Mautic Composer runtime. The package metadata
  allows PHP 8.1+, while the current Mautic 7.2 dependency line requires PHP
  8.2+; use the PHP version required by the selected Mautic release.
- Flarum with its official REST/JSON:API enabled.
- A Flarum API key is recommended for unattended bulk reads. An access token
  is supported when its lifetime and permissions are suitable. The plugin does
  not ask for or store a Flarum password.

Install the immutable release package into Mautic's `plugins/` directory as
`MauticFlarumSyncBundle/`, then run the standard Mautic plugin discovery/cache
workflow. Mautic migrations create the three prefixed plugin tables; no manual
SQL is required. The plugin remains disabled until an operator enables it.

Use v1.0.9 or a later immutable release. v1.0.1 through v1.0.8 are superseded because this
patch adds the standard Symfony/Mautic dependency-injection extension required
for plugin service discovery, registers only concrete runtime services during
Mautic cache compilation, and supplies Doctrine metadata for initial schema
creation. On Mautic 7.1.3, v1.0.6 also repairs a legacy unprefixed table set
created by the platform migration environment and moves it to the detected
Mautic table prefix through the standard plugin migration lifecycle.
If failed earlier attempts left duplicate empty table variants, v1.0.8 removes
only empty duplicates; multiple non-empty variants stop safely for operator
review.

The release package is built reproducibly from the immutable tag in a source
checkout (the build helper is intentionally excluded from the installable
archive):

```bash
bin/build-package.sh v1.0.9 build/MauticFlarumSyncBundle-1.0.9.zip
sha256sum build/MauticFlarumSyncBundle-1.0.9.zip
# macOS alternative: shasum -a 256 build/MauticFlarumSyncBundle-1.0.9.zip
```

The package root is `MauticFlarumSyncBundle/`. Tests and Git metadata are
excluded from the installable archive.

## Flarum API and permissions

The plugin calls `GET {base_url}/api/users` using JSON:API pagination:
`page[limit]`, `page[offset]`, and stable `sort=id`. It never requests all
users in one unbounded request. The API response is allow-listed to these
fields:

| Flarum field | Meaning | Null handling |
| --- | --- | --- |
| `id` | Stable Flarum user identifier | Required |
| `email` | User email | Required for the default match; the email is not assumed verified |
| `displayName` | Current display name | Nullable |
| `username` | Flarum username | Nullable |
| `lastSeenAt` | Last activity timestamp | Nullable and may be absent |

The configured API identity must be allowed to list users (`GET /api/users`)
and to see the fields needed by the selected mapping. Flarum's `searchUsers`
permission controls user-list searching in Flarum 1.x; an API key belonging to
an administrator or a purpose-built integration identity is the least
surprising choice. If Flarum returns 401, 403, a transport error or invalid
JSON:API, the dashboard and CLI show a categorized safe error.

See the official [Flarum REST API documentation](https://docs.flarum.org/rest-api/)
for API keys, access tokens and JSON:API behavior.

## Configuration and mapping

Open Mautic → Settings → Plugins → **Flarum → Mautic contacts**. Configure:

- Flarum base URL, authentication method, API key/access token;
- timeout, TLS verification, retry count, Flarum page size (1–100) and run
  batch size (1–500);
- first-match source field, default `email`;
- editable mapping for `email`, `displayName`, `username`, and `lastSeenAt`.

The mapping selectors list published native and existing custom Mautic contact
fields. Defaults are only suggestions and remain editable. The plugin never
creates a custom field automatically. Unmapped contact fields are not written.
If the selected Flarum email is not confirmed in Flarum, the plugin still
maps the value; it does not invent verification or change Flarum's status.

## Optional Mautic tag

The feature settings contain a multi-select populated only from already
existing Mautic tags. If one or more tags are selected, each selected tag is
added idempotently; an empty selection adds no tags. Existing contact tags are
preserved, and a later setting change does not remove an old tag. The plugin
never creates a tag automatically. If a selected tag is deleted after
configuration, the run stops with a clear safe error before advancing the
checkpoint; choose another existing tag or leave the selection empty.

Field explanations are available as hover tooltips and are not rendered as
paragraphs below the controls.

## Running and checkpoints

The dashboard offers connection test, manual resume/full runs, dry-run, reset
checkpoint, counters including `tags_added`, and a safe run log. The CLI
command is:

```bash
php bin/console mautic:flarum:sync [--limit=50] [--resume|--full] \
  [--dry-run] [--reset-checkpoint]
```

`--resume` is the default. A resume without `--limit` uses the configured run
batch size; `--full` starts at offset zero and scans to the end unless an
explicit `--limit` is supplied. `--limit` stops after that many users without
declaring a completed pass. `--reset-checkpoint` clears the stored offset
first. `--dry-run` reads and calculates changes but does not write contacts,
mappings or checkpoints.

The checkpoint is advanced after each confirmed user decision, including an
explicit skip/ambiguous result, so a failed run resumes at the last confirmed
user. A page-fetch/network failure does not move it. Full-pass completion is
recorded; a later ordinary resume starts a new idempotent pass. When Flarum
does not provide a reliable `updatedAt` cursor, periodic full scans are the
safe operating model.

## Data safety

The mapping table stores only Flarum ID, Mautic contact ID, mapped-value hash,
`last_seen_at`, status, timestamps and a sanitized error. The run log stores
counters, mode, checkpoint and sanitized error text. API tokens, passwords,
password hashes, login tokens, raw Flarum payloads and user secrets are never
stored or logged. The single-run lock prevents concurrent sync jobs.

## Future reverse synchronization

v1 deliberately has no Mautic → Flarum write path and no conflict policy. The
API client interface, source mapping model and plugin-owned mapping table leave
room for a separately designed reverse direction with explicit authorization,
field ownership and conflict semantics.

## Compatibility and acceptance

The source declares Mautic 6/7 because that is the supported v1 dependency
range. Exact compatibility is recorded only after the plugin-owned checks and
the corresponding Operations acceptance. Host acceptance on
`https://news.show-master.ru/` is owned by SalesSnap-Operation and is not
claimed by this repository.

## Development

```bash
composer validate --strict --no-check-publish
composer install
composer lint
composer test
```

The canonical behavior contract is [ALGORITHM.md](ALGORITHM.md). It must stay
in sync with source and meaningful behavioral tests.
