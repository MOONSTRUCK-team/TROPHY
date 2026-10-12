<?php

namespace App\Enums;

enum UserRole: string
{
    case Student = 'student';
    case Startup = 'startup';
    case Mentor = 'mentor';
    case Administrator = 'administrator';
}
