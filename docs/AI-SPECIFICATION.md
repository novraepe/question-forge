# AI Assistant Specification

## 1. Objectives

AI supports: - Question generation. - Distractor generation. -
Explanation/feedback generation. - Question rewriting. - Bloom taxonomy
suggestion. - Question quality analysis. - Document question extraction.

AI output is always a candidate. Teacher review is mandatory before
approval.

## 2. Provider abstraction

Define an internal contract similar to:

``` php
interface AIProviderInterface
{
    public function generateQuestions(GenerateQuestionsInput $input): AIResult;
    public function extractQuestions(ExtractQuestionsInput $input): AIResult;
    public function analyzeQuestion(AnalyzeQuestionInput $input): AIResult;
    public function rewriteQuestion(RewriteQuestionInput $input): AIResult;
}
```

Provider adapters: - OpenAI. - Anthropic. - OpenAI-compatible endpoint.

Use capability flags because providers may differ in structured output,
image input, token limits, and tool support. Do not leak vendor response
objects into domain code.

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

This is an application-level example, not Moodle XML. Define a formal
JSON Schema in code and version it.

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

-   Run provider calls asynchronously.
-   Set per-provider timeout and bounded retries.
-   Apply user/organization rate limits and quotas.
-   Record provider, model, task, token usage, latency, status, and
    sanitized error.
-   Do not log API keys or full sensitive prompts.
-   Allow provider/model configuration through secure server-side
    settings.
-   Add cancellation where feasible.
-   Prevent duplicate generation on retried jobs with idempotency keys.

## 9. Privacy and retention

-   Minimize content sent to AI.
-   Do not send student personal data.
-   Make provider/data-processing configuration explicit to
    administrators.
-   Define retention for input/output payloads.
-   Redact secrets and unnecessary personal data.
-   Never expose provider credentials to the browser.

## 10. Evaluation

Maintain an AI evaluation set containing: - Good examples. - Ambiguous
examples. - Missing answer keys. - Multiple correct answers. -
Distractors with subtle errors. - Indonesian technical terminology. -
Prompt injection embedded in source documents.

Measure extraction field accuracy, answer-key preservation, schema
validity, and human correction rate. Do not treat model self-reported
confidence as a calibrated probability.
