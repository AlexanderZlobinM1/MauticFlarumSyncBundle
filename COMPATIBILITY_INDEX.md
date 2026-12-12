# MauticFlarumSyncBundle compatibility index

Last reviewed: 2026-12-12.

## v1.0.11 request compatibility

- Release: [v1.0.11](https://github.com/AlexanderZlobinM1/MauticFlarumSyncBundle/releases/tag/v1.0.11)
- Tag target: `1d318e156afee8b1a4aabfdaf7606001304063a5`
- Archive SHA-256: `3f656124be95b373d5e49ca17cda4b89ceb0bcb5848fa76905f2299fc3a07667`

Flarum 2.0.2 and 1.8.22 upstream API sources accept `sort=username`
for users. Flarum 2.0.2 uses offset pagination with a maximum page size of
50. The 25-test, 153-assertion suite verifies bounded query parameters,
continuation after a short page with a next link, and mocked dry runs.
The ZIP rebuilt byte-for-byte and its GitHub download passed the checksum.
The installed Mautic copy was inspected separately. Its first live dry run
requires the released client, an API response from the production Flarum
2.0.2 endpoint and the rotated credential.

## v1.0.10 release evidence

- Release: [v1.0.10](https://github.com/AlexanderZlobinM1/MauticFlarumSyncBundle/releases/tag/v1.0.10)
- Canonical source: `AlexanderZlobinM1/MauticFlarumSyncBundle`, branch `main`
- Tag target: `9d6189a893410e2cd0244ece2e17a2e29ac014fc`
- Archive: `MauticFlarumSyncBundle-1.0.10.zip`
- SHA-256: `5ba874cfe4383cda921dba0a9fe9b9f1f79b4888efb7fba8e8c75c82aeff3f58`

Composer validation, PHP lint, 24 PHPUnit tests with 123 assertions, and two
byte-identical ZIP builds passed. The local suite used PHP 8.5.10 and
`mautic/core-lib` 7.2.3 from the dependency lock. Controller tests cover a real
Mautic admin role, guest and insufficient-role denial, disabled integration
denial, form CSRF, dashboard rendering, and an admin dry run for one mocked
Flarum user. Tag selection and idempotent writes remain covered by unit tests.

| Target | Status | Evidence |
| --- | --- | --- |
| Mautic 6.x and 7.2.0 | unknown | No exact runtime check of v1.0.10. |
| Mautic core-lib 7.2.3 | compatible_limited | Plugin-owned tests against pinned dependencies. Installation, migrations and browser operation were outside this check. |
| Mautic 7.1.3 / PHP 8.4.27 | manual patch verified | On an active v1.0.9 installation, patched plugin files restored the admin dashboard from HTTP 403 to 200. Anonymous requests still redirect to sign-in. The v1.0.10 ZIP lifecycle is unverified. |
| Flarum REST/JSON:API | mock tests passed | In the live connection check the configured endpoint returned HTTP 200 with HTML. The plugin correctly rejected that response. The live sync run count stayed at zero. |

Historical evidence: v1.0.8 previously passed the manual Mautic 7.1.3 lifecycle
and prefixed schema checks. Unmodified v1.0.9 reproduced the administrator
dashboard denial. Its code was manually patched in place for this check.
