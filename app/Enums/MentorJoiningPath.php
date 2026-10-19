<?php

namespace App\Enums;

enum MentorJoiningPath: string
{
    case SelfRegistration = 'self_registration';
    case Invitation = 'invitation';
    case AdminCreated = 'admin_created';
}
