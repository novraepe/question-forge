# Deployment Specification

## 1. Components

Production deployment requires: - Linux VM/server. - PHP runtime
compatible with selected Laravel release. - Nginx or equivalent web
server. - MySQL for application data, queues, cache, and sessions. - Queue worker process manager
(systemd/Supervisor or deployment platform equivalent). - Laravel
scheduler. - Private file storage. - HTTPS. - Backup destination. -
Optional isolated document-conversion worker.

Install Poppler's `pdftotext` on the web server to preview PDF text as an
Asisten AI reference. Set `AI_REFERENCE_PDFTOTEXT` if the executable is
outside `/usr/bin/pdftotext`. The upload form uses the smaller of 5 MB and
the PHP upload limit per file.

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
SESSION_SECURE_COOKIE=true

LOG_CHANNEL=stack
LOG_STACK=daily
LOG_DAILY_DAYS=14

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
IMPORT_SOURCE_RETENTION_DAYS=30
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
upload consent are also required. The scheduler runs
`questionforge:imports:prune` daily. By default, it removes sources and
parsed content 30 days after the last update of a completed, failed, or
cancelled batch. Queued work and batches awaiting review remain
available. A failed batch whose source expired can be uploaded again.
The command keeps files still referenced by Bank Soal and preserves
batch status and links to confirmed questions.

### AI assistant configuration

An operator can grant platform access to an existing account:

```bash
php artisan questionforge:platform-admin admin@example.test --no-interaction
php artisan questionforge:platform-admin admin@example.test --revoke --no-interaction
```

The **Settings → AI** page manages the assistant and document import
connections separately. Settings saved there take effect for subsequent
requests and jobs. **Gunakan konfigurasi server** restores the selected
section's environment settings. Use an HTTPS application URL when entering
API keys over the network. To approve additional custom HTTPS destinations,
set `AI_SETTINGS_ALLOWED_ORIGINS` to comma-separated origins with optional
ports. The origins of both existing server-configured AI URLs are included
automatically.

In **Settings → AI**, a platform administrator can add independent
connections and enable models for question generation. **Ambil daftar
model** and **Tes koneksi** use the current form values. The structured
probe sends a small synthetic request and may use provider quota. Save
the connection to publish its enabled models, then set the assistant
default. Jobs keep their selected connection and model across retries.
Rotating the key at the same endpoint also applies to queued jobs.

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

Refresh cached configuration and restart workers after changing values in
the environment. The scheduler runs `questionforge:ai:prune` daily.
Keep `APP_KEY` available to the web and worker processes for decrypting
stored AI settings and payloads.

### Moodle XML exports

Enable PHP's XMLWriter and DOM extensions on the export worker. The
`exports` queue creates artifacts on `MOODLE_EXPORT_DISK`. The web and
worker processes need access to the same private disk. The
`questionforge:exports:prune` scheduler task removes expired artifacts
daily and keeps the history. Downloads expire after 14 days by default.

### Paket kuis Moodle

Siapkan instalasi Moodle terpisah untuk pembuat paket. Pilih versi Moodle
yang sama dengan atau lebih lama dari Moodle tujuan. Gunakan
`MOODLE_BUILDER_BRANCH=501` untuk Moodle 5.1 (default) atau
`MOODLE_BUILDER_BRANCH=311` untuk Moodle 3.11. Gunakan database dan
direktori data khusus pembuat paket. Proses worker harus
dapat membaca `config.php` instalasi tersebut, menjalankan PHP CLI Moodle,
dan menulis ke direktori data Moodle. Pembuat paket memakai API backup
Moodle standar dan membuat kursus sementara untuk tiap pekerjaan.

Atur `MOODLE_BUILDER_CONFIG` dengan path absolut ke `config.php` Moodle
pembuat paket. Atur `MOODLE_BUILDER_PHP` dengan executable PHP CLI
yang kompatibel dengan instalasi tersebut. Atur branch yang sama pada web
dan worker. Selesaikan antrean paket sebelum mengganti branch. Web dan worker berbagi
`MOODLE_EXPORT_DISK`. Worker paket menggunakan reservasi 240 detik.

```bash
php artisan migrate --force --no-interaction
php artisan queue:work moodle-packages --queue=moodle-packages --timeout=180 --no-interaction
```

Uji Restore pada kursus staging Moodle tujuan. Setelah uji berhasil,
atur `MOODLE_QUIZ_PACKAGES=true` pada web dan worker, segarkan cache
konfigurasi, lalu mulai ulang worker. Di **Ekspor Moodle → Pengaturan Moodle**,
admin organisasi mengaktifkan fitur dan menetapkan kursus untuk tiap guru.
Di Moodle tujuan, berikan kemampuan Restore aktivitas dan pengelolaan kuis
lewat peran pada kursus yang sesuai.

## 6. Backups and recovery

Capture the MySQL database and the files on every private disk in the
same backup window. Preserve the deployed commit identifier, storage
settings, and `APP_KEY` in the deployment inventory or secret manager.
The original application key is required to read encrypted AI job
payloads. Keep backup credentials and archives access-controlled.

### Create a backup with local private storage

Place the application in maintenance mode, pause the scheduler, and
drain active HTTP requests and workers before capturing both copies.
Use the configured database name and a MySQL client option file readable
only by the backup operator.

```bash
backup_dir="/srv/backups/questionforge/$(date -u +%Y%m%dT%H%M%SZ)"
install -d -m 0700 "$backup_dir"
umask 077
mysqldump --defaults-extra-file=/run/secrets/questionforge-db.cnf \
  --single-transaction --no-tablespaces --set-gtid-purged=OFF \
  questionforge > "$backup_dir/database.sql"
tar -czf "$backup_dir/private.tar.gz" -C storage/app private
(cd "$backup_dir" && sha256sum database.sql private.tar.gz > SHA256SUMS)
```

Check the database dump, archive, and checksum commands for success
before marking the backup usable. Resume normal operation after both
copies finish. For additional disks, capture a consistent snapshot of
each disk in the same window and record where it must be restored.

### Restore into an isolated environment

Provision an empty MySQL database and a separate storage root. Boot the
recorded application version with the original `APP_KEY` and the restored
database and storage configuration. Keep the restore's workers and
scheduler paused until the restored job states have been checked.

```bash
(cd "$backup_dir" && sha256sum --check SHA256SUMS)
mysql --defaults-extra-file=/run/secrets/questionforge-restore.cnf \
  questionforge_restore < "$backup_dir/database.sql"
tar --no-same-owner --no-same-permissions -xzf "$backup_dir/private.tar.gz" \
  -C /srv/questionforge-restore/storage/app
```

Verify migration status, organization membership, question and revision
counts, browser rendering of a private image, access to an unexpired
Moodle download, and decryption of a retained AI result. Reconcile
pending jobs before enabling the workers. Record the backup date,
application version, destination, and verification results.

## 7. Monitoring

Use `/up` for HTTP liveness. Run the operations command from the
application environment for a database-backed status snapshot.

```bash
php artisan questionforge:ops:check --no-interaction
php artisan questionforge:ops:check --json --no-interaction
```

The snapshot reports total, ready, reserved, and delayed jobs per queue,
plus the age of the oldest ready job in seconds. A growing ready age
indicates processing is falling behind. Check the recorded queue driver
and the queues watched by each worker. Review recent worker failures
and each workflow's failed counter separately. The same incident can
appear in both counts.

The `document_import.completed` and `moodle_export.completed` log events
include IDs, status, duration, and counts. `ai_assistant.response` includes
provider, model, latency, and reported token usage. Failure logs carry
the job ID and a normalized reason. Keep logs rotated and restrict
access to them. Monitor HTTP errors, storage growth, and database and
worker resources with the deployment environment's monitoring service.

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
