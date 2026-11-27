# Deployment Specification

## 1. Components

Production deployment requires: - Linux VM/server. - PHP runtime
compatible with selected Laravel release. - Nginx or equivalent web
server. - MySQL for application data, queues, cache, and sessions. - Queue worker process manager
(systemd/Supervisor or deployment platform equivalent). - Laravel
scheduler. - Private file storage. - HTTPS. - Backup destination. -
Optional isolated document-conversion worker.

## 2. Environments

Maintain separate: - Local development. - Automated test/CI. -
Staging. - Production.

Do not use production AI credentials or Moodle credentials in local/test
environments.

## 3. Environment variables

Example names only; actual configuration must match application code:

``` dotenv
APP_NAME=QuestionForge
APP_ENV=production
APP_DEBUG=false
APP_URL=https://questionforge.example

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=questionforge
DB_USERNAME=questionforge_app
DB_PASSWORD=

QUEUE_CONNECTION=database
DB_QUEUE_RETRY_AFTER=90
CACHE_STORE=database
SESSION_DRIVER=database

FILESYSTEM_DISK=local
QUESTION_MEDIA_DISK=local

AI_DEFAULT_PROVIDER=openai
AI_DEFAULT_MODEL=
AI_API_BASE_URL=
AI_API_KEY=
AI_DAILY_ORGANIZATION_JOBS=50
AI_DAILY_USER_JOBS=15
AI_PAYLOAD_RETENTION_DAYS=30

DOCUMENT_IMPORT_DISK=local
DOCUMENT_MAX_UPLOAD_MB=25
# Optional OpenAI-compatible chat completions endpoint
DOCUMENT_IMPORT_AI_URL=
DOCUMENT_IMPORT_AI_KEY=
DOCUMENT_IMPORT_AI_MODEL=
MOODLE_EXPORT_DISK=local
EXPORT_ARTIFACT_RETENTION_DAYS=14
```

Do not commit real secrets. Use secret manager/environment injection.

## 4. Deployment steps

1.  Provision infrastructure.
2.  Configure DNS and HTTPS.
3.  Create least-privilege database user.
4.  Set the database queue, cache, and session drivers.
5.  Deploy application code.
6.  Install locked Composer/frontend dependencies.
7.  Configure environment secrets.
8.  Run database migrations.
9.  Build frontend assets.
10. Configure storage permissions.
11. Configure queue workers.
12. Configure Laravel scheduler.
13. Configure private upload/export storage.
14. Run health checks and smoke tests.
15. Verify backup jobs.
16. Test restore procedure.

### Initial organization setup

After migrating, provision any required account and assign the first
organization administrator.

```bash
php artisan questionforge:user:create "Nama Admin" admin@example.test
php artisan questionforge:organization:create "Nama Sekolah" admin@example.test --no-interaction
```

The account creation command prompts for the initial password twice with
hidden input. Users who forget their password contact the application
administrator. A server operator can assign a new password through the
same hidden prompts.

```
php artisan questionforge:user:reset-password admin@example.test
```

## 5. Worker processes

Run the Laravel scheduler to remove unattached question images after 24
hours. Images attached to drafts remain subject to the application’s
retention policy.

Laravel stores pending jobs in MySQL and records terminal failures in
`failed_jobs`. Use a process manager to supervise the database worker.

```bash
php artisan queue:work database --queue=default,imports,ai,exports --timeout=60 --no-interaction
```

Keep `DB_QUEUE_RETRY_AFTER` longer than the longest worker or job
timeout. Use dedicated workers for individual queues as load grows.

Set timeouts and retry policies per job type. Avoid unlimited retries.
Ensure worker restarts after deployment and memory limits are monitored.

For document imports, enable PHP's DOM, Fileinfo, Mbstring, and ZIP
extensions on both the web server and worker. Enable PCNTL for worker
timeouts. Point both processes at the same private storage. For the
default 25 MiB document limit, set PHP's `upload_max_filesize` to at least
`25M`, `post_max_size` to at least `30M`, and the reverse proxy's request
body limit to at least 30 MiB. Local `composer dev` listens to `default`,
`imports`, `ai`, and `exports` automatically.

Set the three `DOCUMENT_IMPORT_AI_*` values to enable an HTTPS endpoint
that supports structured Chat Completions. Organization permission and
upload consent are also required. Source retention is operationally
managed in Sprint 4. Keep any image paths referenced by question media
when pruning import storage.

### AI assistant configuration

Set `AI_DEFAULT_PROVIDER` to `openai`, `anthropic`, or
`openai_compatible`. Set `AI_DEFAULT_MODEL` and inject `AI_API_KEY` on
the server. For an OpenAI-compatible provider, set `AI_API_BASE_URL`
to its HTTPS base including any version prefix, such as
`https://provider.example/v1`. The adapter appends `/chat/completions`.
Use a model that supports structured JSON Schema responses.

Check the configuration locally and optionally send a small synthetic
connectivity request with `--live`.

```bash
php artisan questionforge:ai:check --no-interaction
php artisan questionforge:ai:check --live --no-interaction
```

Refresh cached configuration and restart workers after changing provider
settings. The application scheduler runs `questionforge:ai:prune` daily.
Keep `APP_KEY` available to both the web and worker processes for decrypting
stored AI payloads.

### Moodle XML exports

Enable PHP's XMLWriter and DOM extensions on the export worker. The
`exports` queue creates artifacts on `MOODLE_EXPORT_DISK`. The web and
worker processes need access to the same private disk. The
`questionforge:exports:prune` scheduler task removes expired artifacts
daily and keeps the history. Downloads expire after 14 days by default.

## 6. Backups

Back up: - MySQL database. - Original documents while retained. -
Question media. - Export artifacts if required by retention policy. -
Configuration metadata (never plaintext secrets).

Perform periodic restore tests. A backup that has never been restored is
not a verified backup.

## 7. Monitoring

Monitor: - HTTP error rate. - Queue depth and job age. - Failed jobs. -
Import duration/failure rate. - AI latency and error rate. - Export
duration/failure rate. - Storage usage. - Database performance. - Worker
memory/CPU.

## 8. Production checklist

-   APP_DEBUG=false.
-   HTTPS enforced.
-   Secrets injected securely.
-   Queue workers supervised.
-   Scheduler active.
-   Uploads private.
-   Export downloads authorized.
-   Database backup active.
-   Restore test completed.
-   Log rotation configured.
-   Health checks available.
-   Moodle staging compatibility suite passed.
