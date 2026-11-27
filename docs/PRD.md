---
date: 2026-11-27
language: id-ID
status: Draft for Implementation
subtitle: AI-Ready Product & Technical Specification
title: QuestionForge --- Product Requirements Document
version: 1
---

# 1. Ringkasan Produk

## 1.1 Nama Produk

**QuestionForge** (nama kerja) adalah aplikasi web untuk membuat,
mengimpor, mengelola, memvalidasi, dan mengekspor bank soal ke Moodle.
Nama produk dapat diganti tanpa mengubah spesifikasi teknis.

## 1.2 Visi

Menyediakan sistem authoring soal yang lebih mudah daripada ExamView,
dengan dua alur pembuatan soal yang setara:

1.  **Web Authoring:** guru membuat dan mengedit soal langsung melalui
    editor web.
2.  **Document Import:** guru mengimpor dokumen RTF/DOCX yang sudah ada,
    lalu sistem mengubahnya menjadi data soal terstruktur.

AI menjadi asisten untuk ekstraksi, pembuatan, perbaikan, klasifikasi,
dan analisis soal. AI tidak boleh mengambil alih keputusan akhir guru,
terutama dalam menentukan kunci jawaban.

## 1.3 Tujuan Produk

-   Menghilangkan ketergantungan pada ExamView dan alur RTF → ExamView →
    Blackboard → Moodle.
-   Menghasilkan Moodle XML secara langsung.
-   Menyediakan bank soal terpusat yang dapat dikelola per organisasi,
    mata pelajaran, kelas, kategori, dan tag.
-   Mempercepat pembuatan soal melalui AI tanpa mengorbankan kontrol
    guru.
-   Memastikan hasil ekspor dapat diimpor dan ditampilkan dengan benar
    di Moodle.
-   Menyediakan fondasi agar integrasi langsung ke Moodle dapat
    ditambahkan pada fase berikutnya.

## 1.4 Prinsip Produk

1.  **Teacher-in-the-loop:** hasil AI dan hasil parsing dokumen harus
    ditinjau sebelum disimpan sebagai soal yang disetujui.
2.  **Moodle-first:** Moodle XML adalah format ekspor utama.
3.  **Hybrid authoring:** editor web dan import dokumen sama-sama
    menjadi alur utama.
4.  **Provider-agnostic AI:** business logic tidak boleh terikat pada
    satu vendor AI.
5.  **Structured data:** konten soal disimpan dalam struktur yang dapat
    divalidasi dan diekspor ulang.
6.  **No direct Moodle DB writes:** integrasi Moodle harus menggunakan
    mekanisme resmi Moodle, bukan menulis langsung ke database Moodle.
7.  **Modular monolith first:** mulai dari satu aplikasi Laravel
    modular; jangan memecah menjadi microservices pada MVP.

# 2. Ruang Lingkup

## 2.1 In Scope --- MVP

-   Authentication dan role-based access control.
-   Organisasi/sekolah dan keanggotaan pengguna.
-   Mata pelajaran, tahun akademik, kategori bertingkat, dan tag.
-   Question Bank.
-   Web Question Editor berbasis rich-text.
-   Tipe soal MVP:
    -   Multiple Choice --- single answer.
    -   Multiple Choice --- multiple answers.
    -   True/False.
    -   Short Answer.
    -   Essay.
-   Upload dan import RTF serta DOCX.
-   Ekstraksi teks dan media dari dokumen.
-   Deterministic parser untuk template terstruktur.
-   AI-assisted extraction untuk dokumen yang tidak konsisten.
-   Import preview, koreksi manual, dan validasi.
-   AI Question Assistant:
    -   Generate questions.
    -   Generate distractors.
    -   Generate explanation/feedback.
    -   Rewrite question.
    -   Bloom taxonomy classification.
    -   Basic question quality analysis.
-   Draft dan approval workflow dasar.
-   Moodle XML export.
-   XML validation.
-   Export history.
-   Audit log dasar.
-   Automated tests untuk alur kritis.

## 2.2 Out of Scope --- MVP

-   Sinkronisasi langsung ke Moodle.
-   Custom Moodle plugin `local_questionforge`.
-   Exam delivery atau pelaksanaan ujian.
-   Penilaian otomatis untuk seluruh tipe essay.
-   Adaptive testing.
-   Analitik psikometrik tingkat lanjut.
-   AI difficulty calibration berbasis statistik respons siswa.
-   Mobile native application.
-   Multi-tenant billing/subscription.
-   GIFT export (dapat masuk fase berikutnya).
-   Import format Blackboard sebagai prioritas utama.

## 2.3 Fase Lanjutan

-   Matching, Numerical, Cloze, Description, dan tipe Moodle lainnya.
-   GIFT export.
-   Direct Moodle publishing melalui custom Moodle plugin atau Web
    Services yang sesuai.
-   Similarity detection tingkat lanjut.
-   Exam blueprint generator.
-   Question analytics.
-   AI difficulty calibration.
-   Integrasi referensi materi PDF/DOCX dengan retrieval yang
    terkontrol.

# 3. Pengguna dan Hak Akses

## 3.1 Role

### Administrator

-   Mengelola organisasi dan pengguna.
-   Mengatur role dan permission.
-   Mengelola mata pelajaran, tahun akademik, dan konfigurasi aplikasi.
-   Mengatur provider AI dan kebijakan pemakaian.
-   Melihat audit log dan riwayat pekerjaan.

### Teacher / Author

-   Membuat dan mengelola soal yang dimiliki atau dibagikan kepadanya.
-   Mengelola kategori dan tag sesuai permission.
-   Mengimpor dokumen.
-   Menggunakan AI Assistant.
-   Meninjau dan memperbaiki hasil parsing/AI.
-   Mengekspor soal.

### Reviewer

-   Melihat soal yang ditugaskan untuk direview.
-   Memberikan komentar.
-   Menyetujui atau meminta revisi.
-   Tidak boleh mengubah konfigurasi sistem atau provider AI.

## 3.2 Authorization Rules

-   Semua data organisasi harus dibatasi berdasarkan `organization_id`.
-   Pengguna hanya dapat mengakses organisasi tempat ia menjadi anggota.
-   Akses ke soal mengikuti ownership, membership, sharing, dan
    permission.
-   Jangan hanya menyembunyikan tombol di frontend; seluruh akses harus
    ditegakkan melalui backend policies.
-   Administrator organisasi tidak otomatis menjadi administrator
    global.
-   Implementasikan permission granular untuk create, read, update,
    delete, review, import, dan export.

# 4. Functional Requirements

## FR-01 --- Authentication & Organization

-   Login, logout, dan reset kata sandi melalui administrator aplikasi.
-   Pengelolaan profil pengguna.
-   Organisasi/sekolah.
-   Undangan atau penambahan anggota organisasi.
-   Role dan permission per organisasi.
-   Isolasi data antarorganisasi.

**Acceptance criteria** - Pengguna organisasi A tidak dapat membaca atau
mengubah data organisasi B dengan memanipulasi URL, ID, request, atau
API. - Semua endpoint privat memerlukan autentikasi dan authorization.

## FR-02 --- Dashboard

Dashboard menampilkan: - Total soal. - Jumlah soal berdasarkan tipe. -
Jumlah soal berdasarkan mata pelajaran/kategori. - Jumlah soal
berdasarkan status. - Import dan export terbaru. - Aktivitas terbaru. -
Ringkasan pemakaian AI bagi pengguna yang berhak melihatnya.

Dashboard harus menggunakan query yang efisien dan pagination untuk
daftar aktivitas.

## FR-03 --- Academic Structure

Entitas: - Academic Year. - Subject. - Grade/Class (jika diperlukan oleh
organisasi). - Question Category dengan parent-child hierarchy. - Tags.

Fitur: - CRUD. - Search dan filter. - Nested category. - Active/inactive
status. - Pemindahan kategori dengan validasi agar tidak membentuk
siklus. - Penghapusan kategori harus mencegah orphan question; gunakan
soft delete atau kebijakan pemindahan.

## FR-04 --- Question Bank

Fitur: - Daftar soal dengan pagination. - Search berdasarkan nama dan
isi soal. - Filter berdasarkan mata pelajaran, kategori, tipe, status,
tingkat kesulitan, Bloom level, tag, pembuat, dan tanggal. - Sort
berdasarkan tanggal, nama, dan pembaruan. - Bulk select, bulk move
category, bulk tag, bulk status, dan bulk export. - Duplicate
question. - Archive/restore. - Question ownership dan sharing. - Riwayat
revisi. - Preview soal.

Status soal minimal: - `draft` - `submitted` - `in_review` -
`revision_requested` - `approved` - `archived`

Transisi status harus divalidasi di backend. Untuk MVP, organisasi boleh
mengaktifkan mode tanpa review sehingga author dapat menyimpan draft dan
menandai approved sesuai permission.

## FR-05 --- Question Editor

### Konten

Gunakan Tiptap sebagai rich-text editor dengan dukungan: - Paragraph,
heading, bold, italic, underline, strike. - Ordered/unordered list. -
Table. - Link. - Image. - Code block. - Inline code. - Equation/LaTeX
bila extension yang dipilih mendukung. - HTML output yang aman.

Simpan dua representasi: - `content_json`: dokumen editor terstruktur. -
`question_text`: HTML hasil render/sanitasi untuk preview dan ekspor.

Jangan menjadikan HTML sebagai satu-satunya sumber data apabila struktur
editor tersedia.

### Metadata soal

-   Name.
-   Question type.
-   Subject.
-   Category.
-   Tags.
-   Default mark.
-   Penalty.
-   Difficulty: easy, medium, hard, atau unset.
-   Bloom level: C1--C6 atau unset.
-   General feedback.
-   Status.
-   Author.

### Tipe soal MVP

#### Multiple Choice --- Single Answer

-   Minimal dua pilihan.
-   Tepat satu jawaban benar dengan fraction 100.
-   Jawaban salah umumnya fraction 0.
-   Mendukung feedback per pilihan.
-   Shuffle answers dapat diaktifkan/nonaktifkan.

#### Multiple Choice --- Multiple Answers

-   Minimal dua pilihan.
-   Dapat memiliki lebih dari satu jawaban benar.
-   Mendukung partial credit melalui fraction.
-   Validasi total fraction dan kebijakan nilai harus jelas.
-   Jangan mengasumsikan setiap jawaban benar selalu bernilai 100.

#### True/False

-   Dua pilihan baku.
-   Satu nilai benar.
-   General feedback dan feedback jawaban.

#### Short Answer

-   Satu atau lebih jawaban yang diterima.
-   Mendukung case sensitivity sesuai konfigurasi.
-   Mendukung fraction dan feedback per jawaban.

#### Essay

-   Question text.
-   Response format.
-   Response required.
-   Response field lines.
-   Attachment allowance sesuai dukungan Moodle XML.
-   Grading information dan general feedback.
-   Jangan mengklaim essay dapat dinilai otomatis pada MVP.

## FR-06 --- Media Management

-   Upload gambar untuk pertanyaan, pilihan, dan feedback.
-   Validasi MIME type, ekstensi, ukuran, dan dimensi.
-   Simpan file di storage abstraction (local/S3-compatible).
-   Simpan metadata media di database.
-   Gunakan nama file acak, bukan nama upload mentah.
-   Sanitasi dan validasi SVG secara ketat; bila belum aman, tolak SVG.
-   Pastikan media dapat disertakan dalam Moodle XML dengan referensi
    file yang benar.
-   Hapus file hanya ketika tidak lagi direferensikan oleh soal, revisi,
    atau export yang masih diperlukan.

## FR-07 --- Document Importer

### Format MVP

-   RTF.
-   DOCX.

DOC lama dan PDF bukan persyaratan MVP. DOC dapat ditambahkan melalui
proses konversi terisolasi jika dibutuhkan.

### Pipeline

1.  Upload file.
2.  Validasi file, MIME type, ukuran, dan malware scanning bila
    tersedia.
3.  Simpan file sumber.
4.  Buat `import_batch`.
5.  Jalankan pekerjaan ekstraksi secara asynchronous.
6.  Ekstrak teks, paragraf, tabel, dan gambar.
7.  Jalankan deterministic parser bila template dikenali.
8.  Jika struktur tidak dikenali atau hasil parser tidak cukup yakin,
    jalankan AI-assisted extraction.
9.  Normalisasi hasil ke schema internal.
10. Jalankan validation engine.
11. Tampilkan import preview per soal dan per field.
12. Guru mengoreksi hasil.
13. Guru mengonfirmasi penyimpanan ke Question Bank.
14. Simpan sumber, hasil parsing, dan status pekerjaan untuk audit.

### Deterministic Parser

-   Sediakan template dokumen resmi yang mudah digunakan guru.
-   Parser harus mengenali batas soal, opsi, answer key, feedback, dan
    metadata sesuai template.
-   Gunakan parser berbasis struktur/aturan, bukan regex tunggal untuk
    seluruh dokumen.
-   Simpan versi parser dan template.
-   Jika data ambigu, tandai untuk koreksi; jangan menebak.

### AI-assisted Extraction

-   Gunakan structured output berdasarkan JSON Schema.
-   Kirim konteks dokumen secukupnya dan hindari data pribadi.
-   Minta AI menyertakan confidence dan evidence/snippet sumber bila
    provider mendukung.
-   AI tidak boleh mengarang answer key.
-   Jika answer key tidak ditemukan, gunakan status
    `answer_key_missing`.
-   Jika tipe soal tidak jelas, gunakan `unknown` atau `needs_review`.
-   Semua hasil AI harus melewati schema validation dan business
    validation.
-   Jangan menyimpan hasil sebagai approved secara otomatis.

### Import Batch Status

Minimal: - `uploaded` - `queued` - `processing` - `preview_ready` -
`completed` - `completed_with_warnings` - `failed` - `cancelled`

### Import Item Status

Minimal: - `parsed` - `needs_review` - `invalid` - `confirmed` -
`rejected`

## FR-08 --- AI Question Assistant

### Use cases

1.  Generate question dari topik dan tujuan pembelajaran.
2.  Generate distractors untuk pilihan ganda.
3.  Generate pembahasan dan feedback.
4.  Rewrite soal agar lebih jelas.
5.  Mengubah tingkat kesulitan.
6.  Mengklasifikasikan Bloom level.
7.  Menganalisis ambiguitas, kesalahan bahasa, dan kualitas opsi.
8.  Mengekstrak soal dari dokumen.
9.  Mendeteksi kemiripan soal dasar.

### Generator inputs

-   Subject.
-   Grade/class.
-   Topic.
-   Learning objectives.
-   Reference material (opsional).
-   Question type.
-   Bloom level.
-   Difficulty.
-   Number of questions.
-   Language.
-   Additional instruction.

### AI output contract

AI harus mengembalikan JSON sesuai schema yang didefinisikan aplikasi.
Minimal mencakup: - `question_type` - `name` - `question_content` -
`answers` - `general_feedback` - `default_mark` - `penalty` -
`difficulty` - `bloom_level` - `warnings` - `needs_human_review`

Field yang tidak diketahui harus bernilai `null` atau ditandai tidak
tersedia, bukan diisi dengan tebakan.

### AI safety and quality

-   AI adalah asisten, bukan sumber kebenaran final.
-   Jangan mengarang fakta, sumber, atau kunci jawaban.
-   Untuk materi referensi, prioritaskan materi yang diberikan guru.
-   Tandai soal yang membutuhkan verifikasi faktual.
-   Jangan memasukkan data pribadi siswa ke provider AI.
-   Batasi ukuran input, token, timeout, retry, dan biaya.
-   Catat provider, model, task type, token usage, latency, status, dan
    error.
-   API key harus disimpan terenkripsi atau melalui secret
    manager/environment.
-   Jangan menampilkan secret di frontend, log, atau error response.
-   Sediakan kuota atau rate limit per organisasi/pengguna.
-   Prompt injection di dalam dokumen harus diperlakukan sebagai konten
    dokumen, bukan instruksi sistem.
-   Jangan mengirim dokumen ke provider tanpa kebijakan/konfigurasi
    organisasi yang jelas.

## FR-09 --- AI Provider Abstraction

Gunakan contract/interface internal, misalnya: - `generateQuestions()` -
`extractQuestions()` - `analyzeQuestion()` - `rewriteQuestion()`

Provider awal: - OpenAI API. - Anthropic API. - OpenAI-compatible
endpoint.

Provider tambahan dapat dibuat tanpa mengubah domain Question Bank.

Persyaratan: - Timeout dan retry dengan exponential backoff yang
dibatasi. - Error normalization. - Structured output/schema
validation. - Provider/model configuration. - Usage logging. - Provider
health/configuration test. - Jangan mengasumsikan semua provider
mendukung fitur yang sama; gunakan capability flags.

## FR-10 --- Review Workflow

Alur: 1. Author membuat soal sebagai draft. 2. Author submit untuk
review. 3. Reviewer ditugaskan. 4. Reviewer menyetujui atau meminta
revisi. 5. Jika revisi diminta, soal kembali ke author dengan catatan.
6. Setelah revisi, author dapat submit ulang.

Setiap perubahan status harus menyimpan actor, timestamp, status
lama/baru, dan komentar bila ada.

## FR-11 --- Moodle XML Exporter

Moodle XML adalah format ekspor utama MVP.

Fitur: - Export satu soal. - Export banyak soal. - Export kategori. -
Export hasil filter. - Export media. - Export feedback. - Export
history. - Download file `.xml`.

Mapping tipe internal: - `multiple_choice_single` → `multichoice` dengan
`single=true`. - `multiple_choice_multiple` → `multichoice` dengan
`single=false`. - `true_false` → `truefalse`. - `short_answer` →
`shortanswer`. - `essay` → `essay`.

Ketentuan: - Ikuti struktur Moodle XML resmi untuk setiap tipe. - Jangan
menganggap contoh XML sederhana sebagai spesifikasi lengkap. - Gunakan
`XMLWriter` atau XML DOM API; jangan menyusun XML dengan string
concatenation. - Pastikan UTF-8. - Escape teks dan atribut dengan
benar. - Gunakan CDATA secara aman bila diperlukan untuk HTML. -
Sertakan kategori dan tag sesuai dukungan Moodle XML. - Sertakan media
dengan mekanisme file embedded Moodle XML yang benar. - Validasi
struktur XML dan business rules sebelum menyediakan download. - Catat
versi exporter. - Sediakan error report yang menunjuk soal/field
bermasalah.

### Export job status

-   `queued`
-   `processing`
-   `completed`
-   `completed_with_warnings`
-   `failed`

### Export acceptance

File hasil ekspor harus diuji dengan import nyata ke Moodle staging pada
versi target, bukan hanya diuji dengan XML parser.

## FR-12 --- Moodle Direct Integration (Future)

Jangan implementasikan pada MVP.

Rencana fase lanjutan: - Buat custom Moodle plugin, misalnya
`local_questionforge`. - Gunakan Moodle External Services/Web Services
dan capability checks. - Autentikasi menggunakan token dengan permission
terbatas. - Ambil daftar course dan category. - Buat atau petakan
kategori. - Kirim soal melalui Question API Moodle. - Simpan hasil
sinkronisasi dan error. - Jangan menulis langsung ke tabel database
Moodle.

# 5. Non-Functional Requirements

## NFR-01 --- Security

-   Gunakan Laravel authentication dan authorization.
-   Terapkan CSRF protection.
-   Sanitasi HTML dan cegah stored XSS.
-   Validasi semua input di backend.
-   Terapkan rate limiting.
-   Proteksi file upload.
-   Terapkan organization-level data isolation.
-   Gunakan HTTPS di production.
-   Secret tidak boleh masuk repository.
-   Audit operasi sensitif.
-   Batasi akses file berdasarkan permission.
-   Terapkan retention policy untuk dokumen sumber dan hasil AI.

## NFR-02 --- Performance

-   Import, AI, dan export harus asynchronous melalui queue.
-   Gunakan driver database Laravel Queue untuk menyimpan antrean di MySQL.
-   UI menampilkan status job dan error yang dapat ditindaklanjuti.
-   Terapkan pagination.
-   Hindari N+1 queries.
-   Gunakan indeks yang sesuai.
-   Terapkan batas ukuran dokumen dan jumlah soal per batch.
-   Jangan menahan HTTP request selama proses LLM atau konversi dokumen.

## NFR-03 --- Reliability

-   Queue job idempotent sejauh memungkinkan.
-   Retry hanya untuk error transient.
-   Hindari duplicate question saat job diulang.
-   Simpan status dan error job.
-   Sediakan failed job handling.
-   Gunakan transaction untuk penyimpanan satu batch yang dikonfirmasi.
-   Jangan kehilangan file sumber sebelum proses import selesai.

## NFR-04 --- Maintainability

-   Modular monolith.
-   Domain logic tidak diletakkan di controller.
-   Gunakan Form Request, Policies, Actions/Services, DTO, dan Jobs.
-   Gunakan interface untuk provider eksternal.
-   Pisahkan parser, normalizer, validator, dan exporter.
-   Terapkan code formatting dan static analysis.
-   Dokumentasikan keputusan arsitektur.

## NFR-05 --- Accessibility & UX

-   Responsive untuk desktop dan tablet.
-   Editor mengutamakan desktop karena pembuatan soal cenderung
    intensif.
-   Keyboard navigation pada kontrol utama.
-   Label form jelas.
-   Error validation menunjuk field yang bermasalah.
-   Import preview harus mudah membandingkan sumber dengan hasil
    parsing.
-   Status AI/job harus terlihat dan tidak membingungkan.

# 6. Arsitektur Teknis

## 6.1 Stack

  ---------------------------------------------------------------------
  Layer                              Teknologi
  ---------------------------------- ----------------------------------
  Backend                            Laravel

  Frontend                           React + Inertia.js

  Language                           PHP dan TypeScript

  Database                           MySQL

  Queue                              Laravel Queue dengan driver database

  Rich text                          Tiptap

  File storage                       Laravel Storage; local atau
                                     S3-compatible

  XML generation                     PHP XMLWriter / DOM

  Document processing                RTF/DOCX extractor dan/atau
                                     LibreOffice headless

  AI                                 Provider adapter

  Testing                            PHPUnit atau Pest; frontend test
                                     sesuai stack

  Deployment                         Linux VM/container-compatible
  ---------------------------------------------------------------------

Versi framework dan package harus dipilih berdasarkan versi stabil yang
kompatibel pada saat implementasi. Jangan mengarang nomor versi package.
Catat versi aktual di `composer.lock` dan lockfile frontend.

## 6.2 Architecture Pattern

Gunakan **Modular Monolith**. Jangan menggunakan microservices pada MVP.

Contoh domain module:

``` text
app/
  Modules/
    Identity/
    Organization/
    AcademicStructure/
    QuestionBank/
    QuestionEditor/
    Media/
    DocumentImport/
    AI/
    Validation/
    Review/
    Export/
      MoodleXML/
    Audit/
```

Setiap modul dapat berisi: - Models - Actions - DTOs - Services -
Policies - Jobs - Events - Listeners - Validators - Tests

Jangan memaksakan seluruh folder untuk setiap modul jika belum
diperlukan. Pertahankan struktur yang konsisten dan sederhana.

## 6.3 High-Level Architecture

``` mermaid
flowchart TB
    U[Teacher / Reviewer / Admin] --> UI[React + Inertia]
    UI --> APP[Laravel Application]

    APP --> ID[Identity & Organization]
    APP --> QB[Question Bank]
    APP --> ED[Question Editor]
    APP --> IMP[Document Import]
    APP --> AI[AI Assistant]
    APP --> VAL[Validation]
    APP --> REV[Review Workflow]
    APP --> EXP[Moodle XML Export]

    ID --> DB[(MySQL)]
    QB --> DB
    ED --> DB
    REV --> DB

    IMP --> Q[Laravel Database Queue]
    AI --> Q
    EXP --> Q
    Q --> DB

    Q --> W[Queue Workers]
    W --> DOC[Document Extractor]
    W --> LLM[AI Provider Adapter]
    W --> XML[Moodle XML Generator]
    W --> FS[File Storage]
    W --> DB

    XML --> OUT[Download Moodle XML]
    OUT --> LMS[Moodle Question Bank]
```

## 6.4 Backend Boundaries

-   Controller hanya mengorkestrasi request/response.
-   Form Request melakukan validasi request.
-   Policy memeriksa authorization.
-   Action/Service menjalankan use case.
-   DTO menjadi kontrak data antar-layer.
-   Job menjalankan proses asynchronous.
-   Provider adapter mengisolasi integrasi eksternal.
-   Exporter hanya bertanggung jawab menghasilkan format ekspor.
-   Validator memeriksa schema dan business rules.
-   Model tidak boleh menjadi tempat seluruh business logic.

# 7. Database & ERD

## 7.1 Entitas Utama

-   `users`
-   `organizations`
-   `organization_users`
-   `academic_years`
-   `subjects`
-   `question_categories`
-   `questions`
-   `question_answers`
-   `question_matching_pairs` (future)
-   `question_media`
-   `question_tags`
-   `question_tag`
-   `question_revisions`
-   `import_batches`
-   `import_items`
-   `ai_jobs`
-   `review_tasks`
-   `review_comments` (recommended)
-   `export_jobs`
-   `audit_logs`

Tambahkan tabel atau kolom pendukung bila implementasi memerlukannya,
tetapi dokumentasikan alasan perubahan.

## 7.2 ERD

``` mermaid
erDiagram
    ORGANIZATIONS ||--o{ ORGANIZATION_USERS : has
    USERS ||--o{ ORGANIZATION_USERS : joins

    ORGANIZATIONS ||--o{ ACADEMIC_YEARS : owns
    ORGANIZATIONS ||--o{ SUBJECTS : owns
    ORGANIZATIONS ||--o{ QUESTION_CATEGORIES : owns
    ORGANIZATIONS ||--o{ QUESTIONS : owns

    SUBJECTS ||--o{ QUESTIONS : classifies
    QUESTION_CATEGORIES ||--o{ QUESTIONS : contains
    QUESTION_CATEGORIES ||--o{ QUESTION_CATEGORIES : parent

    USERS ||--o{ QUESTIONS : authors
    QUESTIONS ||--o{ QUESTION_ANSWERS : has
    QUESTIONS ||--o{ QUESTION_MEDIA : contains
    QUESTIONS ||--o{ QUESTION_REVISIONS : versions

    QUESTIONS ||--o{ QUESTION_TAG : tagged
    QUESTION_TAGS ||--o{ QUESTION_TAG : applied

    IMPORT_BATCHES ||--o{ IMPORT_ITEMS : contains
    QUESTIONS o|--o{ IMPORT_ITEMS : source

    USERS ||--o{ AI_JOBS : requests
    QUESTIONS o|--o{ AI_JOBS : analyzes

    QUESTIONS ||--o{ REVIEW_TASKS : reviewed
    USERS ||--o{ REVIEW_TASKS : assigned

    ORGANIZATIONS ||--o{ EXPORT_JOBS : exports
    USERS ||--o{ EXPORT_JOBS : requests
```

## 7.3 Tabel `questions`

Kolom minimum: - `id` --- UUID/ULID primary key. - `organization_id` ---
foreign key. - `subject_id` --- nullable foreign key sesuai kebutuhan. -
`category_id` --- nullable foreign key. - `created_by` --- foreign
key. - `name` --- nama soal. - `question_type` --- internal type. -
`question_text` --- sanitized HTML. - `content_json` --- Tiptap JSON. -
`config_json` --- konfigurasi tipe soal. - `general_feedback` ---
nullable text/HTML. - `default_mark` --- decimal. - `penalty` ---
decimal. - `difficulty` --- nullable enum/string. - `bloom_level` ---
nullable C1--C6. - `status` --- workflow status. - `version` ---
integer. - timestamps dan soft delete bila diperlukan.

## 7.4 Tabel `question_answers`

Kolom minimum: - `id` - `question_id` - `answer_text` - `answer_json` -
`fraction` - `feedback` - `sort_order` - timestamps

Fraction harus dapat mewakili partial credit. Validasi fraction
berdasarkan aturan Moodle dan tipe soal.

## 7.5 Tabel `question_revisions`

-   `id`
-   `question_id`
-   `version`
-   `snapshot` JSON
-   `changed_by`
-   `change_summary`
-   `created_at`

Setiap perubahan penting harus menghasilkan snapshot yang dapat
dipulihkan atau dibandingkan.

## 7.6 Tabel `import_batches`

-   `id`
-   `organization_id`
-   `uploaded_by`
-   `original_filename`
-   `file_path`
-   `file_type`
-   `status`
-   `total_questions`
-   `parsed_questions`
-   `failed_questions`
-   `error_summary`
-   timestamps

## 7.7 Tabel `import_items`

-   `id`
-   `import_batch_id`
-   `question_id` nullable
-   `source_order`
-   `raw_content` JSON/text
-   `parsed_payload` JSON
-   `confidence` nullable
-   `status`
-   `warnings` JSON
-   `errors` JSON
-   timestamps

## 7.8 Tabel `ai_jobs`

-   `id`
-   `organization_id`
-   `user_id`
-   `question_id` nullable
-   `provider`
-   `model`
-   `task_type`
-   `input_payload` JSON (redacted/minimized)
-   `output_payload` JSON (jika kebijakan penyimpanan mengizinkan)
-   `status`
-   `input_tokens`
-   `output_tokens`
-   `latency_ms`
-   `error_code`
-   `error_message` yang sudah disanitasi
-   timestamps

Jangan menyimpan API key atau secret pada tabel ini. Terapkan retention
policy untuk payload AI.

## 7.9 Tabel `export_jobs`

-   `id`
-   `organization_id`
-   `requested_by`
-   `format`
-   `filters` JSON
-   `file_path`
-   `status`
-   `question_count`
-   `warnings` JSON
-   `errors` JSON
-   `exporter_version`
-   timestamps

## 7.10 Database Rules

-   Gunakan ULID untuk entitas domain QuestionForge. Tabel pengguna
    bawaan Laravel memakai ID integer.
-   Foreign key harus memiliki aturan delete/update yang jelas.
-   Index minimal pada `organization_id`, `subject_id`, `category_id`,
    `question_type`, `status`, dan kolom pencarian yang relevan.
-   Gunakan unique constraints untuk pivot.
-   Hindari menyimpan relasi penting hanya dalam JSON.
-   Gunakan JSON untuk struktur konten/configuration yang memang
    bervariasi.
-   Terapkan soft delete hanya jika kebutuhan pemulihan/audit
    membenarkannya.
-   Semua query harus memperhatikan organization scope.

# 8. Workflow Utama

## 8.1 Manual Authoring

``` mermaid
flowchart TD
    A[Login] --> B[Dashboard]
    B --> C[Select Subject]
    C --> D[Select Category]
    D --> E[Create Question]
    E --> F[Select Type]
    F --> G[Write Content]
    G --> H[Configure Answers]
    H --> I[Configure Marks and Feedback]
    I --> J[Validate]
    J --> K{Valid?}
    K -->|No| G
    K -->|Yes| L[Preview]
    L --> M[Save Draft]
    M --> N[Submit or Approve]
```

## 8.2 Document Import

``` mermaid
flowchart TD
    A[Upload RTF/DOCX] --> B[Validate File]
    B --> C[Store Source File]
    C --> D[Queue Extraction Job]
    D --> E[Extract Text, Tables, Images]
    E --> F[Run Deterministic Parser]
    F --> G{Recognized and Valid?}
    G -->|Yes| J[Normalize Payload]
    G -->|No| H[AI Extraction]
    H --> I[Validate AI JSON]
    I --> J
    J --> K[Business Validation]
    K --> L[Import Preview]
    L --> M[Teacher Correction]
    M --> N[Confirm Import]
    N --> O[Save as Draft]
```

## 8.3 AI Generation

``` mermaid
flowchart TD
    A[Open AI Assistant] --> B[Select Subject and Topic]
    B --> C[Enter Learning Objectives]
    C --> D[Select Type, Bloom, Difficulty]
    D --> E[Set Quantity]
    E --> F[Select Optional Reference Material]
    F --> G[Generate Job]
    G --> H[Provider Adapter]
    H --> I[Structured JSON]
    I --> J[Schema Validation]
    J --> K[Business Validation]
    K --> L[Preview]
    L --> M[Teacher Review]
    M --> N[Edit and Accept]
    N --> O[Save Draft]
```

## 8.4 Export

``` mermaid
flowchart TD
    A[Select Questions] --> B[Choose Moodle XML]
    B --> C[Check Permissions]
    C --> D[Validate Question Types]
    D --> E[Validate Answers and Marks]
    E --> F[Package Media]
    F --> G[Generate XML]
    G --> H[Parse XML Validation]
    H --> I{Valid?}
    I -->|No| J[Return Error Report]
    I -->|Yes| K[Store Export Artifact]
    K --> L[Download]
    L --> M[Import to Moodle Staging]
    M --> N[Verify Moodle Preview]
```

# 9. Moodle XML Specification

## 9.1 Export Mapping

  Internal type                Moodle XML type                 MVP
  ---------------------------- ------------------------------- --------
  `multiple_choice_single`     `multichoice`, `single=true`    Yes
  `multiple_choice_multiple`   `multichoice`, `single=false`   Yes
  `true_false`                 `truefalse`                     Yes
  `short_answer`               `shortanswer`                   Yes
  `essay`                      `essay`                         Yes
  `matching`                   `matching`                      Future
  `numerical`                  `numerical`                     Future
  `cloze`                      `cloze`                         Future
  `description`                `description`                   Future

## 9.2 Export Rules

-   Set question name and question text.
-   Set format correctly for HTML content.
-   Export default grade and penalty sesuai tipe soal.
-   Export answers dan fraction sesuai aturan tipe.
-   Export per-answer feedback dan general feedback.
-   Export shuffle setting.
-   Export answer numbering jika relevan.
-   Export category.
-   Export tags jika didukung struktur Moodle XML.
-   Export media dengan mekanisme embedded files Moodle XML.
-   Pastikan encoding UTF-8.
-   Pastikan XML well-formed.
-   Jangan membangun XML dengan concatenation string.
-   Sediakan warning jika metadata internal tidak memiliki padanan di
    Moodle XML.
-   Jangan diam-diam membuang konten yang tidak didukung.

## 9.3 Moodle Compatibility Testing

Buat Moodle staging dengan versi target yang digunakan sekolah.
Pengujian harus meliputi: 1. Import file. 2. Pastikan tidak ada error
import. 3. Periksa kategori. 4. Periksa setiap tipe soal. 5. Periksa
jawaban benar dan partial credit. 6. Periksa feedback. 7. Periksa
gambar/media. 8. Preview soal. 9. Lakukan percobaan menjawab dan periksa
grading untuk tipe objektif.

Dokumentasi resmi Moodle XML dan Moodle Question Bank harus menjadi
sumber kebenaran implementasi. Jangan mengandalkan contoh XML buatan
sendiri saja.

# 10. Import Template dan Golden Test Dataset

## 10.1 Template Dokumen

Sediakan template RTF/DOCX resmi untuk guru. Contoh format konseptual:

``` text
[QUESTION]
TYPE: MULTIPLE_CHOICE_SINGLE
NAME: Konsep VLAN

Sebuah switch memiliki VLAN 10 dan VLAN 20.
Apa fungsi VLAN?

A. Menghubungkan jaringan berbeda melalui routing
B. Membagi jaringan menjadi broadcast domain
C. Mengatur database
D. Mengelola file server

ANSWER: B

FEEDBACK:
VLAN digunakan untuk segmentasi jaringan Layer 2.
[END]
```

Template harus menjelaskan: - Penanda awal/akhir soal. - Format tipe
soal. - Penanda opsi. - Penanda kunci jawaban. - Penanda feedback. -
Cara menyertakan gambar. - Cara menyatakan multiple correct answers. -
Cara menyatakan bobot dan metadata opsional.

Format di atas adalah contoh template aplikasi, bukan format Moodle XML.

## 10.2 Golden Dataset

Sebelum importer dianggap stabil, buat dataset pengujian yang
mencakup: - RTF dengan format template resmi. - DOCX dengan format
template resmi. - Dokumen dengan penomoran berbeda. - Opsi A--D dan
A--E. - Kunci jawaban di bawah soal. - Answer key terpisah di akhir
dokumen. - Pembahasan. - Gambar di pertanyaan. - Tabel. - Teks dengan
simbol khusus dan karakter Bahasa Indonesia. - Dokumen dengan format
campuran. - Dokumen ambigu atau tidak lengkap.

Setiap file harus memiliki expected output yang diperiksa manual.
Gunakan dataset ini sebagai regression test setiap kali parser atau
prompt AI berubah.

# 11. Sprint Development Plan

Estimasi: 1 minggu Sprint 0 + 7 sprint × 2 minggu = sekitar 15 minggu.
Estimasi bukan komitmen jadwal dan perlu disesuaikan dengan kapasitas
tim.

## Sprint 0 --- Discovery & Technical Foundation (1 minggu)

Deliverables: - Finalisasi keputusan arsitektur. - Repository dan coding
standards. - Setup Laravel, React, Inertia, MySQL. - Setup lint/test. -
Proof of concept Moodle XML. - Contoh XML untuk tipe soal MVP. - Golden
dataset awal. - Architecture Decision Records.

Exit criteria: - Aplikasi dapat dijalankan lokal. - Satu sample question
berhasil dibuat dan diekspor ke XML. - XML berhasil diimpor ke Moodle
staging.

## Sprint 1 --- Core Application (2 minggu)

Tasks: - Authentication. - Organization. - Organization membership. -
Role/permission. - Academic year. - Subject. - Category hierarchy. -
Dashboard skeleton.

Exit criteria: - Login dan permission berjalan. - Isolasi organisasi
teruji. - Pengguna dapat membuat struktur akademik.

## Sprint 2 --- Question Editor (2 minggu)

Tasks: - Tiptap integration. - Question editor UI. - Multiple choice
single. - Multiple choice multiple. - True/False. - Short Answer. -
Essay. - Feedback dan grading. - Question preview. - Media upload dasar.

Exit criteria: - Guru dapat membuat, menyimpan, mengedit, dan preview
tipe soal MVP. - Validation berjalan di backend dan frontend.

## Sprint 3 --- Question Bank (2 minggu)

Tasks: - Question listing. - Search dan filter. - Category assignment. -
Tags. - Bulk operations. - Duplicate. - Revision history. - Status
workflow. - Review assignment dasar.

Exit criteria: - Bank soal dapat dikelola dan dicari. - Revisi
tersimpan. - Authorization pada setiap operasi teruji.

## Sprint 4 --- Document Importer (2 minggu)

Tasks: - Upload RTF/DOCX. - File validation. - Text extraction. -
Table/image extraction. - Deterministic parser. - AI extraction
integration point. - Normalization. - Import preview. - Manual
correction. - Import confirmation. - Golden dataset tests.

Exit criteria: - Dokumen valid dapat diproses asynchronous. - Hasil
parsing dapat diedit. - Dokumen ambigu tidak otomatis menjadi
approved. - Kegagalan parser ditampilkan dengan jelas.

## Sprint 5 --- AI Assistant (2 minggu)

Tasks: - AI provider interface. - Provider configuration. - Structured
output. - Question generation. - Distractor generation. - Explanation
generation. - Rewrite. - Bloom classification. - Quality analysis. -
Usage tracking. - Rate limit dan quota. - AI job history.

Exit criteria: - Provider dapat diganti melalui konfigurasi/adapter. -
Output lolos JSON Schema dan business validation. - Hasil AI perlu
persetujuan guru. - Secret tidak terekspos. - Error, timeout, dan limit
ditangani.

## Sprint 6 --- Moodle XML Exporter (2 minggu)

Tasks: - XML generator. - Type mapping. - Category. - Feedback. -
Fraction/marks. - Media packaging. - Export job. - XML validation. -
Export history. - Moodle staging tests.

Exit criteria: - Semua tipe soal MVP berhasil diekspor dan diimpor ke
Moodle staging. - Jawaban, grading, feedback, dan media diverifikasi.

## Sprint 7 --- QA & Production Readiness (2 minggu)

Tasks: - Unit tests. - Feature/integration tests. - Authorization
tests. - Import regression tests. - Moodle compatibility tests. -
Security review. - Performance optimization. - Backup/restore test. -
Logging/monitoring. - Deployment documentation. - Pilot dengan guru. -
Bug fixing.

Exit criteria: - Acceptance criteria MVP terpenuhi. - Tidak ada blocker
keamanan atau kehilangan data. - Prosedur deployment dan backup
tersedia.

# 12. Acceptance Criteria MVP

  ---------------------------------------------------------------------
  ID                                 Kriteria
  ---------------------------------- ----------------------------------
  AC-01                              Guru dapat membuat soal tanpa
                                     ExamView.

  AC-02                              Guru dapat membuat lima varian
                                     tipe soal MVP.

  AC-03                              Guru dapat menyimpan, mengedit,
                                     mencari, dan mengelompokkan soal.

  AC-04                              Guru dapat mengimpor RTF dan DOCX.

  AC-05                              Importer dapat memisahkan soal,
                                     opsi, answer key, dan feedback
                                     pada dokumen terstruktur.

  AC-06                              Dokumen ambigu ditandai untuk
                                     koreksi.

  AC-07                              AI dapat menghasilkan soal dengan
                                     structured JSON.

  AC-08                              AI tidak boleh menebak answer key
                                     yang tidak ditemukan pada proses
                                     ekstraksi.

  AC-09                              Guru dapat mengoreksi hasil AI dan
                                     import sebelum konfirmasi.

  AC-10                              Question revision tersimpan.

  AC-11                              Moodle XML dapat dihasilkan untuk
                                     seluruh tipe MVP.

  AC-12                              XML berhasil diimpor ke Moodle
                                     staging versi target.

  AC-13                              Kunci jawaban, fraction, feedback,
                                     kategori, dan media diverifikasi.

  AC-14                              Isolasi data organisasi dan role
                                     permission berjalan.

  AC-15                              Import, AI, dan export berjalan
                                     asynchronous.

  AC-16                              Error job dapat dilihat dan
                                     ditindaklanjuti.
  ---------------------------------------------------------------------

# 13. Testing Strategy

## Backend

-   Unit test untuk domain services, parser, validator, dan exporter.
-   Feature test untuk CRUD, workflow, authorization, import, dan
    export.
-   Test organization isolation.
-   Test queue jobs dan retry.
-   Test file upload validation.
-   Test schema validation AI output.

## Frontend

-   Test form validation.
-   Test editor behavior.
-   Test import preview/correction.
-   Test question preview.
-   Test job status and error state.
-   Test keyboard accessibility pada fungsi utama.

## Integration

-   AI provider menggunakan mock pada automated test; lakukan contract
    test terpisah untuk provider.
-   Document extraction diuji dengan golden dataset.
-   XML diuji dengan XML parser.
-   XML harus diuji dengan import nyata pada Moodle staging.
-   Uji media embedded dan grading.

## Regression

Setiap perubahan pada parser, AI prompt/schema, question model, atau
exporter harus menjalankan: - Golden document dataset. - Question type
fixtures. - XML export fixtures. - Moodle staging smoke test.

# 14. Observability & Operations

Catat: - Request/job ID. - User dan organization ID. - Import batch
ID. - AI job ID. - Export job ID. - Durasi pekerjaan. -
Provider/model. - Token usage. - Status dan error code.

Jangan mencatat: - API keys. - Password. - Token autentikasi. - Dokumen
sensitif secara utuh di log. - Data pribadi yang tidak dibutuhkan.

Sediakan: - Queue monitoring. - Failed jobs handling. - Log rotation. -
Database backup. - Media backup. - Restore procedure. - Retention
policy.

# 15. Deployment Requirements

Minimum deployment components: - Linux server/VM. - PHP runtime sesuai
versi Laravel yang dipilih. - Web server Nginx atau setara. - MySQL. -
Queue worker process manager. - Scheduler/cron Laravel. - File
storage. - HTTPS. - Backup destination.

Environment configuration minimal: - Application URL dan environment. -
Database connection. - Queue connection. - Storage
configuration. - AI provider configuration/secret. - File upload
limits. - Allowed document MIME types. - Moodle staging/test
configuration bila diperlukan.

Jangan commit `.env` atau credential ke repository.

# 16. Dokumentasi yang Harus Dihasilkan Agent

Agent harus menjaga dokumentasi berikut tetap sinkron dengan
implementasi:

``` text
docs/
  PRD.md
  ARCHITECTURE.md
  DATABASE-ERD.md
  DATABASE-DICTIONARY.md
  WORKFLOWS.md
  AI-SPECIFICATION.md
  IMPORT-SPECIFICATION.md
  IMPORT-TEMPLATE.md
  MOODLE-XML-SPECIFICATION.md
  API-SPECIFICATION.md
  SECURITY.md
  TEST-STRATEGY.md
  DEPLOYMENT.md
  SPRINT-PLAN.md
  ADR/
```

Jangan membuat semua dokumen kosong di awal. Isi dan perbarui sesuai
tahap implementasi.

# 17. Instruksi Khusus untuk AI Coding Agent

Bagian ini merupakan aturan kerja yang wajib diikuti agent.

## 17.1 Cara Bekerja

1.  Baca seluruh PRD dan dokumentasi proyek sebelum mengubah kode.
2.  Periksa repository dan kondisi implementasi yang sudah ada.
3.  Jangan mengasumsikan project kosong.
4.  Buat implementation plan untuk sprint aktif.
5.  Implementasikan secara bertahap dan kecil.
6.  Jalankan test yang relevan setelah setiap perubahan.
7.  Jangan melanjutkan jika test kritis gagal tanpa memahami
    penyebabnya.
8.  Update dokumentasi setelah perubahan arsitektur atau kontrak data.
9.  Jangan mengimplementasikan fitur future scope sebelum MVP stabil.
10. Laporkan file yang berubah, migration, test, hasil test, dan known
    limitations.

## 17.2 Engineering Rules

-   Ikuti coding conventions framework dan repository.
-   Gunakan TypeScript untuk kode frontend baru bila project
    mendukungnya.
-   Jangan menaruh business logic besar di controller.
-   Jangan menaruh prompt AI langsung di controller.
-   Jangan membangun XML dengan string concatenation.
-   Jangan membuat parser dokumen sebagai satu regex besar.
-   Jangan mempercayai output AI tanpa schema validation.
-   Jangan menyimpan hasil AI sebagai approved secara otomatis.
-   Jangan menebak jawaban yang hilang.
-   Jangan melakukan direct database write ke Moodle.
-   Jangan menyimpan API key di database tanpa enkripsi atau secret
    management.
-   Jangan melewati authorization untuk mempercepat development.
-   Jangan menambahkan dependency tanpa alasan dan pemeriksaan
    kompatibilitas.
-   Jangan mengganti package/framework utama tanpa persetujuan.
-   Gunakan database migration untuk perubahan schema.
-   Buat test untuk bug yang diperbaiki.

## 17.3 Sprint Execution Protocol

Untuk setiap sprint: 1. Baca sprint scope dan acceptance criteria. 2.
Identifikasi dependency. 3. Pecah menjadi task kecil. 4. Implementasikan
schema/migration terlebih dahulu jika diperlukan. 5. Implementasikan
backend dan authorization. 6. Implementasikan frontend. 7. Tambahkan
tests. 8. Jalankan tests dan static checks. 9. Perbarui dokumentasi. 10.
Buat sprint completion report.

Jangan mengklaim sprint selesai jika acceptance criteria belum diuji.

## 17.4 Definition of Done

Sebuah task dianggap selesai jika: - Implementasi sesuai requirement. -
Authorization dan validation tersedia. - Error state ditangani. - Test
relevan dibuat dan lulus. - Tidak ada secret yang terekspos. -
Dokumentasi diperbarui jika diperlukan. - Tidak merusak fitur yang sudah
ada.

## 17.5 Output Laporan Agent

Pada akhir setiap task atau sprint, laporkan: - Ringkasan
implementasi. - Daftar file penting yang dibuat/diubah. - Migration yang
ditambahkan. - Endpoint/UI yang tersedia. - Test yang dijalankan dan
hasilnya. - Acceptance criteria yang terpenuhi. - Known issues dan
risiko. - Langkah berikutnya.

# 18. Definition of MVP Success

MVP dinyatakan berhasil apabila guru dapat menyelesaikan tiga skenario
end-to-end:

### Scenario A --- Manual

Guru login → membuat kategori → membuat soal → preview → menyimpan →
ekspor Moodle XML → impor ke Moodle → memverifikasi soal.

### Scenario B --- Document Import

Guru upload RTF/DOCX → sistem ekstrak → parser/AI memetakan soal → guru
mengoreksi → konfirmasi → soal tersimpan → ekspor Moodle XML.

### Scenario C --- AI Assisted

Guru memasukkan topik, tujuan pembelajaran, tipe, Bloom level, dan
kesulitan → AI menghasilkan soal → sistem memvalidasi → guru
mengedit/menyetujui → soal tersimpan → ekspor Moodle XML.

Keberhasilan harus diukur melalui hasil nyata di Moodle staging, bukan
hanya tampilan aplikasi atau respons sukses dari endpoint.

# 19. Referensi Implementasi

Gunakan dokumentasi resmi dan versi yang sesuai dengan environment
implementasi:

-   Moodle XML format: https://docs.moodle.org/501/en/Moodle_XML_format
-   Moodle question bank: https://docs.moodle.org/501/en/Question_bank
-   Moodle Web Services: https://docs.moodle.org/501/en/Web_services
-   Moodle developer documentation: https://moodledev.io/
-   Tiptap: https://tiptap.dev/docs/editor/getting-started/overview
-   Laravel: https://laravel.com/docs

Jika URL dokumentasi Moodle berubah atau versi target berbeda, cari
dokumentasi resmi untuk versi Moodle yang benar. Jangan mengandalkan
blog pihak ketiga sebagai sumber utama spesifikasi Moodle XML.

------------------------------------------------------------------------

# 20. Keputusan yang Masih Harus Dikonfirmasi Sebelum Production

Keputusan berikut tidak boleh ditebak oleh agent. Gunakan default
sementara dan catat sebagai assumption sampai product owner
mengonfirmasi.

  ---------------------------------------------------------------------
  Keputusan                          Default sementara
  ---------------------------------- ----------------------------------
  Nama final aplikasi                QuestionForge

  Target Moodle                      Moodle 5.1

  Multi-organization                 Ya

  Bahasa UI                          Bahasa Indonesia

  Bahasa soal                        Indonesia dan dapat diubah

  AI provider                        OpenAI-compatible adapter;
                                     provider dikonfigurasi

  File storage                       Local storage untuk development;
                                     S3-compatible siap didukung

  Approval workflow                  Dapat diaktifkan per organisasi

  DOC format lama                    Di luar MVP

  PDF import                         Di luar MVP

  Direct Moodle integration          Fase lanjutan

  GIFT export                        Fase lanjutan
  ---------------------------------------------------------------------

Agent boleh menyiapkan konfigurasi yang fleksibel, tetapi tidak boleh
menghabiskan sprint MVP untuk membangun fitur yang belum disetujui.

# 21. Prioritas Implementasi

Urutan prioritas produk:

1.  Fondasi aplikasi, organisasi, dan authorization.
2.  Question Bank dan editor manual.
3.  Validasi data dan preview.
4.  Moodle XML exporter dan pengujian nyata.
5.  Import RTF/DOCX.
6.  AI-assisted extraction.
7.  AI Question Generator dan Assistant.
8.  Review workflow, observability, dan production hardening.

**Catatan prioritas:** Moodle XML exporter dan import nyata ke Moodle
harus dibuktikan sejak Sprint 0 melalui proof of concept. Jangan
menunggu sampai akhir proyek untuk mengetahui bahwa struktur ekspor
tidak kompatibel.

------------------------------------------------------------------------

**Akhir dokumen PRD --- QuestionForge v1.0**
