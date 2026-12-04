# QuestionForge Document Import Template

## 1. Purpose

This template is the recommended teacher-friendly document format for
reliable RTF/DOCX parsing. The template is an application-specific
source format, not Moodle XML.

## 2. Example: single-answer multiple choice

``` text
[QUESTION]
TYPE: MULTIPLE_CHOICE_SINGLE
NAME: Konsep VLAN
MARK: 1

Sebuah switch memiliki beberapa VLAN.
Apa fungsi utama VLAN?

A. Menghubungkan jaringan berbeda melalui routing
B. Membagi jaringan menjadi beberapa broadcast domain
C. Mengatur database
D. Mengelola file server

ANSWER: B

FEEDBACK:
VLAN digunakan untuk segmentasi jaringan Layer 2.
[END]
```

## 3. Example: multiple-answer

``` text
[QUESTION]
TYPE: MULTIPLE_CHOICE_MULTIPLE
NAME: Fungsi switch
MARK: 2

Pilih semua pernyataan yang benar tentang switch Layer 2.

A. Meneruskan frame berdasarkan MAC address
B. Dapat memisahkan broadcast domain menggunakan VLAN
C. Selalu melakukan routing antar-subnet
D. Mempelajari MAC address melalui frame yang diterima

ANSWER: A, B, D

[END]
```

## 4. Example: true/false

``` text
[QUESTION]
TYPE: TRUE_FALSE
NAME: VLAN
MARK: 1

VLAN dapat digunakan untuk segmentasi jaringan secara logis.

ANSWER: TRUE

FEEDBACK:
VLAN memisahkan broadcast domain secara logis.
[END]
```

## 5. Example: short answer

``` text
[QUESTION]
TYPE: SHORT_ANSWER
NAME: Perintah membuat VLAN

Perintah Cisco IOS untuk membuat VLAN 20 pada global configuration mode adalah ...

ANSWER: vlan 20

CASE_SENSITIVE: false

[END]
```

## 6. Example: essay

``` text
[QUESTION]
TYPE: ESSAY
NAME: Analisis VLAN
MARK: 10

Jelaskan manfaat penerapan VLAN pada jaringan sekolah dan berikan dua contoh penerapannya.

[END]
```

## 7. Example of matching

``` text
[QUESTION]
TYPE: MATCHING
NAME: Perangkat dan fungsi jaringan
MARK: 3

Jodohkan setiap perangkat dengan fungsi utamanya.

PAIR: Router | Menghubungkan jaringan yang berbeda
PAIR: Switch | Meneruskan frame berdasarkan alamat MAC
PAIR: Access point | Menyediakan akses nirkabel ke jaringan

[END]
```

Use 3–12 `PAIR` paragraphs after the prompt, one per pair. Each line
uses the first `|` to separate the plain-text statement from its match.
Fill both sides and keep the statements and matches unique within their
respective lists. The pairs supply the answer key.

## 8. Template rules

-   `[QUESTION]` starts a question.
-   `[END]` ends a question.
-   Put each marker, metadata field, and option on its own paragraph.
-   `TYPE` is required.
-   `NAME` is recommended.
-   `MARK` is optional and defaults according to application policy.
-   Use `ANSWER` for multiple choice, true/false, and short answer.
-   Use `PAIR` for matching questions. Essays are graded manually.
-   Multiple answer keys are comma-separated.
-   `FEEDBACK` is optional.
-   Option markers use `A.`, `B.`, `C.`, etc.
-   Do not use the same marker for both answer options and unrelated
    list items inside a question unless the parser template explicitly
    supports it.
-   If an answer key is missing, leave it missing. Do not invent it.
-   Rich formatting and images should be tested using the provided
    official DOCX/RTF template.

## 9. Per-answer percentages

Use the optional line `FRACTIONS` to set the percentage for each answer.
For multiple choice, use the option letters. Keep `ANSWER` in agreement
with the options that have positive percentages.

```text
ANSWER: A, B
FRACTIONS: A=60, B=40, C=-10, D=0
```

For short answer, use the order in `ANSWER`, starting at 1.

```text
ANSWER: Menghubungkan jaringan | Menghubungkan perangkat
FRACTIONS: 1=100, 2=50
```

When the line is absent or empty, the usual percentages apply.
AI template exports use `TEXT_ENCODING: ESCAPED` as the first paragraph
inside each question block. In those blocks, `\`, `\|`, and `\n`
encode a literal backslash, a vertical bar, and a line break in
names, short answers, and pairs. A leading backslash on a body,
option continuation, or feedback paragraph quotes that paragraph as
literal text.

## 10. Teacher guidance

1.  Download the official template from QuestionForge.
2.  Duplicate the question block for each question.
3.  Keep `[QUESTION]` and `[END]` markers.
4.  Use supported `TYPE` values.
5.  Check answer keys before upload.
6.  Upload and inspect the preview.
7.  Correct warnings before confirming import.
