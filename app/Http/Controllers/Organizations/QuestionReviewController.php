<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\QuestionBank\ReviewQuestion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\ReviewQuestionRequest;
use App\Models\Organization;
use App\Models\Question;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class QuestionReviewController extends Controller
{
    public function store(ReviewQuestionRequest $request, Organization $organization, Question $question, ReviewQuestion $review): RedirectResponse
    {
        $review->handle(
            $organization,
            $request->user(),
            $question,
            $request->string('action')->toString(),
            $request->integer('reviewer_id'),
            $request->filled('comment') ? $request->string('comment')->toString() : null,
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Perubahan review disimpan.']);

        return in_array($request->input('action'), ['approve', 'request_revision'], true)
            ? to_route('organizations.reviews.index', $organization)
            : to_route('organizations.questions.show', [$organization, $question]);
    }
}
