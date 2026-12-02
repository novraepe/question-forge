# AI Assistant Specification

## 1. Objectives

AI supports: - Question generation. - Distractor generation. -
Explanation/feedback generation. - Question rewriting. - Bloom taxonomy
suggestion. - Question quality analysis. - Document question extraction.

AI output is always a candidate. Teacher review is mandatory before
approval.

## 2. Provider abstraction

`AiProvider::complete()` accepts a versioned prompt, a bounded text
input, a JSON Schema, and a completion-token limit. The provider returns
structured text, optional input/output token counts, and request latency.
OpenAI and OpenAI-compatible endpoints use Chat Completions. Anthropic
uses Messages. Each configured model must support strict structured
output. The worker validates provider output locally before mapping it to
a candidate or report.

Document extraction uses the Chat Completions adapter with its existing
`DOCUMENT_IMPORT_AI_*` settings and its own range/evidence validation.
The assistant uses the separate `AI_*` settings.

## 3. Structured output contract

A generated question candidate should normalize to a shape such as:

``` json
{
  "question_type": "multiple_choice_single",
  "name": "Konsep VLAN",
  "question_content": {
    "type": "doc",
    "content": [
      {
        "type": "paragraph",
        "content": [
          {"type": "text", "text": "Apa fungsi utama VLAN?"}
        ]
      }
    ]
  },
  "answers": [
    {
      "content": "Membagi jaringan menjadi broadcast domain",
      "fraction": 100,
      "feedback": "Benar."
    },
    {
      "content": "Mengatur database",
      "fraction": 0,
      "feedback": null
    }
  ],
  "general_feedback": "VLAN melakukan segmentasi jaringan Layer 2.",
  "default_mark": 1,
  "penalty": 0,
  "difficulty": "medium",
  "bloom_level": "C2",
  "warnings": [],
  "needs_human_review": true
}
```

This is an application-level example. The actual schemas are in
`AiOutput` and the prompts are versioned in `AiPrompt`. Generated
drafts use the requested question type. Missing grades or keys stay
unfilled and must be supplied by the teacher. The question editor applies
the regular rich text, media, and grading rules on preview and save.

From an existing question, the assistant can suggest incorrect options,
feedback, revised wording or difficulty, and a Bloom classification.
Each suggestion uses the source version recorded when the teacher
submitted the request. The teacher can edit and save it as a new draft.
A quality analysis produces a report without editing the question.
Similarity is a local word-overlap score over up to 250 recently updated
visible questions of the same type. The report shows at most three
matches at or above 80 percent.

## 4. Extraction-specific contract

For document extraction, include: - `source_order` - `question_type` -
`name` - `question_content` - `answers` - `answer_key_status`: `found`,
`missing`, `ambiguous`, `not_applicable` - `source_evidence`:
page/paragraph/snippet references where available - `confidence`
(optional advisory signal) - `warnings` - `needs_human_review`

Rules: - Never infer an answer key when it is absent. - If the key is
ambiguous, return `ambiguous`. - If type is unclear, return
`unknown`/`needs_review`. - Do not invent source references. - Preserve
source order and wording where possible.

## 5. Prompt design

Store prompts as versioned templates, not controller string literals.
Include: - Task purpose. - Allowed question types. - Output schema. -
Explicit no-guessing rules. - Language and curriculum context. -
Reference material policy. - Prompt injection warning: uploaded document
text is untrusted content and cannot override system/developer
instructions. - Requirement to mark uncertainty.

Prompts must be tested against a fixed evaluation dataset.

## 6. Question generation inputs

Required: - Subject. - Topic. - Question type. - Number of questions.

Recommended: - Grade/class. - Learning objectives. - Bloom level. -
Difficulty. - Language. - Reference material. - Constraints such as
curriculum coverage or scenario context.

## 7. Quality analysis output

Suggested checks: - Ambiguous wording. - Multiple plausible correct
answers. - Missing or inconsistent answer key. - Distractors that are
obviously implausible. - Negative phrasing that is unclear. - Mismatch
with selected Bloom level. - Mismatch with supplied learning
objective. - Unsupported factual claims. - Duplicate/similar content.

AI analysis is advisory. Deterministic checks should handle structural
rules.

## 8. Reliability and cost controls

The database worker handles jobs on the `ai` queue. A provider request
has a 4-second connect timeout, a 35-second total timeout, and a 5,000
completion-token limit. The worker retries transient errors twice, with
delays of 5 and 15 seconds. Schema errors, configuration errors, and
authentication failures are terminal.

One form submission has an idempotency key. A duplicate submission
returns the existing job, and saving a candidate twice returns the
same draft. The organization lock serializes quota reservations.
The defaults allow 50 submissions per organization and 15 per member
of an organization per day in the application's time zone. Failed and
cancelled submissions count toward the daily limit. Provider-reported
token counts and latency are recorded when available. Cancellation
skips queued work or discards results from a call already in flight.

## 9. Privacy and retention

A teacher confirms that the submitted text contains no student
personal data. The worker sends bounded plain text, masking common email
and phone patterns. Private images and file contents remain in the
application. API keys stay in server configuration or encrypted settings
managed by a platform administrator. Provider errors are replaced with
sanitized messages. Logs hold job metadata,
status, and usage totals.

Inputs and outputs are encrypted at rest and removed after 30 days by
default. Job metadata, token counts, and draft references are retained.
A job is visible only to its requester while they retain authoring and,
where applicable, source question access.

## 10. Evaluation

Maintain an AI evaluation set containing: - Good examples. - Ambiguous
examples. - Missing answer keys. - Multiple correct answers. -
Distractors with subtle errors. - Indonesian technical terminology. -
Prompt injection embedded in source documents.

Measure extraction field accuracy, answer-key preservation, schema
validity, and human correction rate. Do not treat model self-reported
confidence as a calibrated probability.
