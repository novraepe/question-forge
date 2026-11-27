<?php

namespace App\Models;

enum QuestionStatus: string
{
    case Draft = 'draft';
    case Submitted = 'submitted';
    case InReview = 'in_review';
    case RevisionRequested = 'revision_requested';
    case Approved = 'approved';
    case Archived = 'archived';

    public function allowsEditing(): bool
    {
        return in_array($this, [self::Draft, self::RevisionRequested, self::Approved], true);
    }
}
