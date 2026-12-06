# Changelog

All notable changes to this plugin are documented here.

## [1.0.0] - 2026-12-06

Initial immutable v1 release candidate for Flarum users → Mautic contacts.

- Official Flarum REST/JSON:API user pagination with stable ordering.
- API key, access token and public-read modes with timeout, TLS and retries.
- Editable mapping for email, displayName, username and nullable lastSeenAt.
- Idempotent contact matching, duplicate-safe mapping and changed-field writes.
- Prefixed migrations, per-user checkpointing, full-pass marker and lock.
- CLI, settings/dashboard connection test, dry-run and safe run log.
- No reverse synchronization, secret logging or automatic custom-field creation.
