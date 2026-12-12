# Changelog

All notable changes to this plugin are documented here.

## [1.0.11] - 2026-12-12

- Sort Flarum users by username with page sizes up to 50. The Flarum
  2.0.2 and 1.8.22 API sources both support this query.
- Continue when a short page advertises another page.
- Keep a previously cleared contact-field mapping empty when reopening settings.

## [1.0.10] - 2026-12-12

- Authorize dashboard, connection test and manual sync through the authenticated
  Mautic user's administrator flag and the integration's published status.
- Send Mautic's AJAX CSRF header alongside the form's own CSRF token.
- Render the dashboard in Mautic's layout and link to the legacy plugin list.
- Keep unexpected infrastructure errors out of the dashboard and sync log.

## [1.0.9] - 2026-12-08

- Replace the single tag switch and selector with an optional multi-select of
  existing Mautic tags: an empty selection adds no tags.
- Existing contact tags remain untouched and selected tags stay idempotent.
- Render every field hint as a translated hover tooltip instead of text below
  the field, with English, Russian and Serbian locale coverage.

## [1.0.8] - 2026-12-07

- Safely consolidate empty duplicate table variants left by failed prefix
  repairs, preserving a single non-empty variant and refusing ambiguous data.
- v1.0.7 is superseded by this corrective migration.

## [1.0.7] - 2026-12-07

- Correctly normalize database-qualified schema names while repairing the
  prefix, including the Mautic 7.1.3 migration environment.
- v1.0.6 is superseded; the repair remains a standard plugin migration.

## [1.0.6] - 2026-12-07

- Repair the legacy unprefixed tables produced by the Mautic 7.1.3 migration
  environment by renaming all three tables to the detected Mautic prefix.
- v1.0.5 is superseded by this prefix-correction patch; no manual SQL is
  required.

## [1.0.5] - 2026-12-07

- Fix the Doctrine metadata column-name callback used during Mautic cache
  compilation and fresh-install schema creation.
- v1.0.4 is superseded by this installability patch.

## [1.0.4] - 2026-12-07

- Add Doctrine metadata for the three plugin-owned tables so a fresh Mautic
  install creates the schema during the standard plugin install lifecycle.
- Existing installations continue through the prefixed plugin migrations;
  v1.0.3 is superseded by this schema-install patch.

## [1.0.3] - 2026-12-07

- Register only concrete runtime services instead of autowiring DTOs with
  scalar constructors during Mautic 7 container compilation.
- v1.0.2 is superseded by this Mautic 7.1.3 installability patch.

## [1.0.2] - 2026-12-07

- Add the standard Symfony/Mautic dependency-injection extension so Mautic 7
  discovers the plugin services during cache compilation and plugin reload.
- v1.0.1 is superseded by this installability patch.

## [1.0.1] - 2026-12-07

Optional existing Mautic tag support added before host acceptance.

- Administrator-controlled tag switch and selector populated only from existing tags.
- Idempotently adds the selected tag without removing existing tags or creating a replacement.
- Dry-run, counters and the safe run log report tag additions.
- Update migration adds the tag counter to existing installations.
- Focused disabled, selected, repeated and deleted-tag tests.

## [1.0.0] - 2026-12-06

Initial immutable v1 release candidate for Flarum users → Mautic contacts.

- Official Flarum REST/JSON:API user pagination with stable ordering.
- API key, access token and public-read modes with timeout, TLS and retries.
- Editable mapping for email, displayName, username and nullable lastSeenAt.
- Idempotent contact matching, duplicate-safe mapping and changed-field writes.
- Prefixed migrations, per-user checkpointing, full-pass marker and lock.
- CLI, settings/dashboard connection test, dry-run and safe run log.
- No reverse synchronization, secret logging or automatic custom-field creation.
