# Moodle XML Export Specification

## 1. Objective

Generate Moodle XML from QuestionForge's canonical question model.
Moodle XML is the primary MVP export format.

Official documentation: -
https://docs.moodle.org/501/en/Moodle_XML_format -
https://docs.moodle.org/501/en/Question_bank - https://moodledev.io/

Verify the exact target Moodle version and current documentation before
implementation.

## 2. Type mapping

  Internal type              Moodle XML type               MVP
  -------------------------- ----------------------------- --------
  multiple_choice_single     multichoice, `single=true`    Yes
  multiple_choice_multiple   multichoice, `single=false`   Yes
  true_false                 truefalse                     Yes
  short_answer               shortanswer                   Yes
  essay                      essay                         Yes
  matching                   matching                      Future
  numerical                  numerical                     Future
  cloze                      cloze                         Future
  description                description                   Future

## 3. Export preflight

Before generating XML: - Verify organization scope and permission. -
Verify supported type. - Verify question name and text. - Verify default
mark and penalty. - Verify answer count and answer fractions. - Verify
correct-answer rules for type. - Verify feedback/content validity. -
Verify media references and storage access. - Verify no unsupported
content is silently omitted.

Return structured errors with question ID and field path.

## 4. XML generation

-   Use PHP `XMLWriter` or DOM APIs.
-   Do not concatenate XML strings.
-   Encode as UTF-8.
-   Escape text and attributes.
-   Use CDATA safely for HTML where appropriate.
-   Include Moodle XML root `<quiz>`.
-   Include category question nodes when exporting category
    organization.
-   Use correct Moodle question type structure.
-   Preserve answer fractions and feedback.
-   Preserve general feedback.
-   Preserve shuffle and answer numbering where relevant.
-   Package embedded media using Moodle XML's documented file
    conventions.
-   Include tags if supported by the target format/version.
-   Keep exporter version in export job metadata.

## 5. Multiple choice rules

Single answer: - `single=true`. - Exactly one fully correct answer
should normally have fraction 100. - Incorrect options normally have
fraction 0. - Validate any custom partial-credit behavior against
Moodle's actual rules.

Multiple answers: - `single=false`. - More than one answer may have
positive fraction. - Fractions can represent partial credit and negative
credit according to Moodle semantics. - Do not normalize fractions
without an explicit documented policy. - Test actual grading behavior in
Moodle staging.

## 6. True/False

-   Export as `truefalse`.
-   Export the correct answer using the structure required by the target
    Moodle XML version.
-   Verify feedback and default grade.

## 7. Short answer

-   Export all accepted answer variants.
-   Preserve fraction and case-sensitivity configuration.
-   Validate that at least one accepted answer exists before export.

## 8. Essay

-   Export response format and response options supported by Moodle XML.
-   Export general feedback and grading information where supported.
-   Do not claim automated essay grading unless separately implemented
    and explicitly enabled.

## 9. Media

-   Media must be packaged according to Moodle XML embedded-file
    conventions.
-   Rewrite content references to the Moodle-compatible embedded file
    path.
-   Preserve file names safely; avoid path traversal.
-   Verify image rendering after import to Moodle staging.
-   If a media type is unsupported, return a warning/error rather than
    dropping it silently.

## 10. XML validation

-   Parse generated XML with DOM/libxml.
-   Verify well-formedness.
-   Verify required elements.
-   Verify no unresolved media references.
-   Verify UTF-8 and special characters.
-   Validate type-specific business rules before and after
    serialization.

## 11. Compatibility test matrix

For every MVP type: 1. Generate fixture. 2. Export XML. 3. Parse XML. 4.
Import to target Moodle staging. 5. Preview the question. 6. Answer the
question. 7. Verify grade/fraction. 8. Verify feedback. 9. Verify media.

A successful XML parser check is not sufficient. Real Moodle import is
mandatory for release acceptance.

## 12. Future direct integration

Do not write directly to Moodle database. For direct publishing,
evaluate Moodle Web Services or a custom `local_questionforge` plugin
using Moodle Question APIs and capability checks.
