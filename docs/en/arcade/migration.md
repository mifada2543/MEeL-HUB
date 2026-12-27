# 🗄️ Arcade Database Migration

## Why Migration Is Separate

Arcade used to be a built-in HUB module: the `rooms` and `moves` tables lived in
`database/schema.sql`, and chess-room columns were added by core migration v12.
Now every arcade table is managed by the extension, so core migration v12 is a
no-op and no arcade tables exist in `database/schema.sql` or
`database/migrate.php`.

Two files work together:

| File | Role |
|---|---|
| `arcade/schema.sql` | Full schema (reference & test DB creation) |
| `arcade/migrate.php` | Incremental migration runner for existing installs |

`arcade/schema.sql` is used by test helpers (`tests/DbTestHelper.php`,
`HttpEndpointStubTrait`) to build the test database, and required by
`scripts/ci/build-package.sh` when packaging the addon. `arcade/module.php`
declares both (`schema`, `migration`).

## Arcade Tables

| Table | Origin | Description |
|---|---|---|
| `rooms` | `arcade/schema.sql` | Chess multiplayer rooms |
| `moves` | `arcade/schema.sql` | Chess moves |
| `arcade_song` | `arcade/schema.sql` | Rhythm songs (builtin + custom) |
| `arcade_score` | `arcade/schema.sql` | Rhythm scores |

The `arcade_song.user_id` and `arcade_score.user_id` foreign keys point to
`users.id`; `arcade_score.song_id` points to `arcade_song.id` (both
`ON DELETE CASCADE`).

## `arcade_db_version`

Equivalent to `db_version` in core, this table tracks applied migrations:

```sql
CREATE TABLE arcade_db_version (
    id INT AUTO_INCREMENT PRIMARY KEY,
    version INT NOT NULL,
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

The runner reads `MAX(version)`, then runs every `$migrations` entry with a
higher number. Currently only **v1** creates the four tables.

## Running the Migration

```bash
# From the project root (XAMPP/LAMPP: /opt/lampp/bin/php)
php arcade/migrate.php
```

Runner behavior:

- **CLI only** — web access is denied with `403`.
- Connects using `auth/config.php` (`$conn`); connection failure → exit code 1.
- Creates `arcade_db_version` if missing, reads the current version, then runs
  pending migrations in order.
- Steps use `CREATE TABLE IF NOT EXISTS` and tolerate "already exists"/
  "Duplicate key name" errors, so re-running is safe.
- A version is **recorded only after all steps succeed**. If a step fails, the
  runner exits with code 1 without recording the version, and the failed step
  is retried on the next run.
- An up-to-date database only prints an up-to-date message.

## Adding a New Migration

1. Add a new entry to the `$migrations` array in `arcade/migrate.php`
   (next number, `description`, and the list of SQL/closure steps).
2. Update `arcade/schema.sql` so the reference schema matches the migration
   result.
3. Run `php arcade/migrate.php` and confirm the new version is recorded in
   `arcade_db_version`.
4. Run the arcade tests that touch the schema (see [Testing](testing.md)).

## Standalone Upgrade

The full checklist (backup, replace files, migrate, verify) is in
`arcade/README.md`.

- Updating core does **not** touch the arcade database.
- Updating the Arcade package: copy the new files, then run
  `php arcade/migrate.php`.
- Data in `rooms`, `moves`, `arcade_song`, and `arcade_score` is preserved;
  migrations only add/change structure.
- Removing the `arcade/` folder deletes neither the tables nor their data.
