# MauticFlarumSyncBundle compatibility index

Last reviewed: 2026-12-07.

## Immutable source and artifact

- Release: `v1.0.9` (supersedes `v1.0.0` through `v1.0.8`)
- Canonical remote: `https://github.com/AlexanderZlobinM1/MauticFlarumSyncBundle.git`
- Branch: `main`
- Source commit: `2b7445f9559eb1f9817821d9d252c1e19a0d5fbc`
- Canonical `main`: the v1.0.9 implementation commit plus this compatibility-evidence update
- Installable archive: `MauticFlarumSyncBundle-1.0.9.zip`
- Archive SHA-256: `0b29225db31f438f4f9995d9fbf097a8a88ecde3184821a7bbb9c95551ef954c`
- Release: `https://github.com/AlexanderZlobinM1/MauticFlarumSyncBundle/releases/tag/v1.0.9`
- The v1.0.0 through v1.0.8 artifacts are superseded and must not be used for host acceptance.

## Plugin-owned evidence

The immutable v1.0.9 checkout passes Composer validation with lock
verification, PHP lint, 12 PHPUnit tests with 69 assertions, PSR-4 class
loading for the bundle, API client, integration, migration, controller and
command, dependency-injection extension loading, reproducible archive
inspection, and the migration/update checks.
The suite covers empty tag selection, multiple selected tags, repeat/idempotent
tagging, deleted configured tags, preservation of existing tags, dry-run
accounting, hover-only form hints, and the clean-slate settings contract (old
single-tag keys are not read and no compatibility migration is included).
The local dependency lock resolved `mautic/core-lib` 7.2.3 and the checks ran
on PHP 8.5.10. Local PHP lacks `ext-imap`, so Composer installation used only
the explicit local `--ignore-platform-req=ext-imap`; this is an environment
limitation, not a release requirement. A manual pre-acceptance attempt on the
Mautic 7.1.3 target downloaded v1.0.1 with the expected digest and placed its
files, but standard cache compilation failed because the release lacked the
dependency-injection extension; v1.0.2 through v1.0.7 supplied subsequent
installability and migration corrections. v1.0.8 was manually installed on
`news.show-master.ru` after SHA-256 verification: Mautic 7.1.3/PHP 8.4.27
cache clear passed, plugin reload reported `0 new / 1 updated`, registry
version is `1.0.8`, and the standard prefixed tables are present and empty.
The plugin remains unpublished and no Flarum credentials or sync run was
performed.

| Target | Status | Evidence / limit |
| --- | --- | --- |
| Mautic 6.x | unknown | Composer constraint declared; exact runtime lifecycle not checked. |
| Mautic 7.1.3 | compatible_limited | Exact host lifecycle on `news.show-master.ru`: Mautic 7.1.3/PHP 8.4.27, cache clear, plugin reload, registry v1.0.8, and prefixed migration tables verified; Flarum API/provider acceptance and live sync remain pending. |
| Mautic 7.2.0 | unknown | No exact runtime lifecycle check. |
| Mautic 7.2.3 dependency line | compatible_limited | v1.0.2 static/unit/package/class-loading/extension/migration checks only; no database/cache lifecycle claim. |
| Flarum REST/JSON:API | compatible_limited | Mocked JSON:API pagination, allow-list, nullable `lastSeenAt`, auth/permission error tests; no live forum credential or provider-flow claim. |
| `https://news.show-master.ru/` | installed_lifecycle_only | Earlier user-authorized v1.0.8 manual installation and read-back completed; v1.0.9 has not been installed because the task is pre-production. The plugin is unpublished (`is_published=0`), all three sync tables are empty, and SalesSnap-Operation must perform the configured Flarum acceptance matrix after the new release is approved. |

Unknown targets require an exact clean sandbox and operator-owned host
acceptance before they can be advertised as compatible. The optional existing
Mautic-tag behavior and the Flarum acceptance matrix must be checked by
Operations on the target host before functional sync acceptance; v1.0.8 is
the required installable artifact.
