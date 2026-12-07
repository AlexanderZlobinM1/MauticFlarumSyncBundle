# MauticFlarumSyncBundle compatibility index

Last reviewed: 2026-12-07.

## Immutable source and artifact

- Release: `v1.0.1` (supersedes `v1.0.0`)
- Canonical remote: `https://github.com/AlexanderZlobinM1/MauticFlarumSyncBundle.git`
- Branch: `main`
- Source commit: `f29df9b48df87717035be6eed12437b7f8ed285f`
- Canonical `main`: the same implementation commit plus this compatibility-evidence update
- Installable archive: `MauticFlarumSyncBundle-1.0.1.zip`
- Archive SHA-256: `a37a8ebc2f430e8e2be913897a74fef8a99a9f71261ce4999cc4a6d3dca401c7`
- Release: `https://github.com/AlexanderZlobinM1/MauticFlarumSyncBundle/releases/tag/v1.0.1`
- The v1.0.0 artifact is superseded and must not be used for host acceptance.

## Plugin-owned evidence

The immutable v1.0.1 checkout passes Composer validation with lock
verification, PHP lint, 11 PHPUnit tests with 61 assertions, PSR-4 class
loading for the bundle, API client, integration, migration, controller and
command, reproducible archive inspection, and the migration/update checks.
The suite covers disabled, selected, repeat/idempotent and deleted configured
Mautic tags, including preservation of existing tags and dry-run accounting.
The local dependency lock resolved `mautic/core-lib` 7.2.3 and the checks ran
on PHP 8.5.10. Local PHP lacks `ext-imap`, so Composer installation used only
the explicit local `--ignore-platform-req=ext-imap`; this is an environment
limitation, not a release requirement. No live Mautic database/cache lifecycle
or authenticated Flarum API run was performed.

| Target | Status | Evidence / limit |
| --- | --- | --- |
| Mautic 6.x | unknown | Composer constraint declared; exact runtime lifecycle not checked. |
| Mautic 7.1.3 | unknown | No exact runtime lifecycle check. |
| Mautic 7.2.0 | unknown | No exact runtime lifecycle check. |
| Mautic 7.2.3 dependency line | compatible_limited | v1.0.1 static/unit/package/class-loading/migration checks only; no database/cache lifecycle claim. |
| Flarum REST/JSON:API | compatible_limited | Mocked JSON:API pagination, allow-list, nullable `lastSeenAt`, auth/permission error tests; no live forum credential or provider-flow claim. |
| `https://news.show-master.ru/` | pending Operations | Host acceptance is owned by SalesSnap-Operation; this worker did not mutate or claim the host. |

Unknown targets require an exact clean sandbox and operator-owned host
acceptance before they can be advertised as compatible. The optional existing
Mautic-tag behavior and the v1.0.1 migration must be checked by Operations on
the target host before installation is accepted.
