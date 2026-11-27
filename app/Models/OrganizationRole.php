<?php

namespace App\Models;

enum OrganizationRole: string
{
    case Administrator = 'administrator';
    case Teacher = 'teacher';
    case Reviewer = 'reviewer';
}
