# QuestionForge --- Documentation Index

Dokumentasi ini adalah implementation specification untuk AI coding
agent dan tim pengembang QuestionForge.

## Urutan membaca

1.  `PRD.md` --- kebutuhan produk dan batasan MVP.
2.  `ARCHITECTURE.md` --- arsitektur aplikasi dan batas modul.
3.  `DATABASE-ERD.md` --- relasi entitas.
4.  `DATABASE-DICTIONARY.md` --- definisi tabel dan field.
5.  `WORKFLOWS.md` --- alur manual authoring, import, AI, review, dan
    export.
6.  `AI-SPECIFICATION.md` --- kontrak provider, structured output,
    guardrails.
7.  `IMPORT-SPECIFICATION.md` --- pipeline RTF/DOCX.
8.  `IMPORT-TEMPLATE.md` --- template dokumen untuk guru.
9.  `MOODLE-XML-SPECIFICATION.md` --- mapping dan aturan ekspor.
10. `API-SPECIFICATION.md` --- rancangan endpoint aplikasi.
11. `SECURITY.md` --- kontrol keamanan dan privasi.
12. `TEST-STRATEGY.md` --- strategi pengujian dan golden dataset.
13. `DEPLOYMENT.md` --- kebutuhan deployment dan operasi.
14. `SPRINT-PLAN.md` --- rencana implementasi dan Definition of Done.
15. `ADR/` --- keputusan arsitektur yang perlu dijaga.

## Instruksi utama untuk AI coding agent

-   Baca seluruh dokumen yang relevan sebelum melakukan perubahan.
-   Periksa repository aktual; jangan mengasumsikan repository kosong.
-   Gunakan PRD sebagai sumber kebutuhan produk dan dokumen spesifikasi
    sebagai detail implementasi.
-   Bila terdapat konflik, jangan menebak. Catat konflik, jelaskan
    dampaknya, lalu minta keputusan product owner.
-   Implementasikan satu sprint atau vertical slice pada satu waktu.
-   Jangan mengklaim fitur selesai tanpa test dan bukti acceptance
    criteria.
-   Jangan membangun fitur future scope sebelum MVP stabil.
-   Perbarui dokumentasi dan ADR ketika keputusan teknis berubah.

## Status dokumen

Dokumen ini adalah baseline spesifikasi v1.0. Nilai yang belum
dikonfirmasi harus diperlakukan sebagai assumption, bukan fakta final.
Target Moodle awal adalah Moodle 5.1; verifikasi kembali versi aktual
instance sekolah sebelum membuat exporter final.
