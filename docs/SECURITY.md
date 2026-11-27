# Security and Privacy Specification

## 1. Security objectives

Protect: - Organization and question bank data. - Uploaded source
documents. - Generated export files. - AI provider credentials. - User
accounts and review decisions. - Moodle connection credentials if
introduced later.

## 2. Authentication and authorization

-   Use supported Laravel authentication.
-   Enforce role and permission checks on the backend.
-   Apply organization scope to every tenant-owned query.
-   Use policies for question, import, export, category, and review
    operations.
-   Prevent insecure direct object reference (IDOR).
-   Test cross-organization access explicitly.
-   Avoid relying on frontend route/button visibility.

## 3. File upload security

-   Allowlist file types: RTF and DOCX for MVP.
-   Validate extension, MIME, and file signature where possible.
-   Enforce size and decompression limits.
-   Store uploads outside public web root/private disk.
-   Generate storage names; do not trust uploaded filenames as paths.
-   Consider antivirus/malware scanning.
-   Reject macro-enabled formats and unsupported embedded content.
-   Run document converters in a restricted process with resource/time
    limits.
-   Do not execute macros or scripts.
-   Sanitize extracted HTML before rendering.
-   Prevent path traversal and archive/decompression bombs.

## 4. HTML and editor security

-   Sanitize HTML using a maintained allowlist sanitizer.
-   Restrict dangerous attributes and URL schemes.
-   Block script, event handlers, unsafe iframes, and javascript URLs.
-   Validate link and image URLs.
-   Sanitize content on server before persistence/rendering/export.
-   Treat editor JSON as untrusted input too.

## 5. AI security

-   API keys remain server-side.
-   Store secrets in environment/secret manager or encrypted
    configuration.
-   Never return keys to browser.
-   Do not log secrets.
-   Treat document content as untrusted data and possible prompt
    injection.
-   Clearly separate system instructions from document content.
-   Minimize information sent to providers.
-   Do not send student personal data.
-   Configure provider retention/data-processing policy.
-   Apply quotas and rate limits.
-   Validate AI output before persistence.
-   Require human approval for generated/imported content.

New sources, question images, and exports require a private configured
disk. A local disk rooted in the web directory or public storage is
rejected before writing these artifacts.

## 6. Data privacy and retention

Define configurable retention for: - Original imported files. -
Extracted intermediate content. - AI request/response payloads. - Export
artifacts. - Audit logs.

Delete or anonymize expired artifacts according to policy, while
preserving records required for audit/revision.

The scheduler expires import sources and parsed content for finished
batches, AI payloads, export artifacts, and unattached question images.
Import cleanup preserves files referenced by questions and batch history.
Backup and restore must include authorized media and the original
application encryption key.

## 7. Export security

-   Verify permission before generating and downloading.
-   Store artifacts privately.
-   Use short-lived authorized download URLs or authenticated download
    routes.
-   Do not expose predictable public file paths.
-   Prevent cross-organization download.
-   Clean temporary artifacts after configured retention.

## 8. Operational security

-   HTTPS in production.
-   Secure cookies and session settings.
-   CSRF protection.
-   Rate limiting.
-   Dependency updates and vulnerability review.
-   Least-privilege database and filesystem permissions.
-   Regular backups and restore tests.
-   Log access to sensitive operations.
-   Do not display stack traces in production.

## 9. Security test cases

-   User A cannot read organization B question.
-   User A cannot download organization B export.
-   Reviewer cannot change provider settings.
-   Unauthorized user cannot approve question.
-   Malformed RTF/DOCX is rejected or safely fails.
-   XSS payload in question text is sanitized.
-   Prompt injection in source document cannot override extraction
    rules.
-   AI key does not appear in HTML, JS bundle, logs, or API errors.
-   Expired export artifact cannot be downloaded.
