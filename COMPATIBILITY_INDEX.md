# MauticFlarumSyncBundle compatibility index

Last reviewed: 2026-12-06.

## Immutable source and artifact

- Release: `v1.0.0`
- Canonical remote: `https://github.com/AlexanderZlobinM1/MauticFlarumSyncBundle.git`
- Branch: `main`
- Source commit: `3e67297dc10f501773d71dfe12a9bea579819464`
- Canonical `main` after documentation/test-only evidence updates: `5f2f085`
- Installable archive: `MauticFlarumSyncBundle-1.0.0.zip`
- Archive SHA-256: `e66af078ebfdb6968248bbe1c954427262c618f22af57e9683746b5cc1159d4e`
- Release: `https://github.com/AlexanderZlobinM1/MauticFlarumSyncBundle/releases/tag/v1.0.0`

## Plugin-owned evidence

The immutable v1.0.0 checkout passed Composer validation with lock
verification, PHP lint, six PHPUnit tests with 30 assertions, PSR-4 class
loading for the bundle, API client, integration, migration, controller and
command, and installable archive inspection. Current `main` adds the small
service dry-run test and passes seven tests with 40 assertions. The local
dependency lock resolved `mautic/core-lib` 7.2.3 and the checks ran on PHP
8.5.10. Local PHP lacks `ext-imap`, so Composer installation used only the
explicit local `--ignore-platform-req=ext-imap`; this is an environment
limitation, not a release requirement. No live Mautic database/cache
lifecycle or authenticated Flarum API run was performed.

| Target | Status | Evidence / limit |
| --- | --- | --- |
| Mautic 6.x | unknown | Composer constraint declared; exact runtime lifecycle not checked. |
| Mautic 7.1.3 | unknown | No exact runtime lifecycle check. |
| Mautic 7.2.0 | unknown | No exact runtime lifecycle check. |
| Mautic 7.2.3 dependency line | compatible_limited | Static/unit/package/class-loading checks only; no database/cache lifecycle claim. |
| Flarum REST/JSON:API | compatible_limited | Mocked JSON:API pagination, allow-list, nullable `lastSeenAt`, auth/permission error tests; no live forum credential or provider-flow claim. |
| `https://news.show-master.ru/` | pending Operations | Host acceptance is owned by SalesSnap-Operation; this worker did not mutate or claim the host. |

Unknown targets require an exact clean sandbox and operator-owned host
acceptance before they can be advertised as compatible.
