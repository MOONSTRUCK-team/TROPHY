<?php

namespace App\Enums;

enum OpportunityStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';
}
