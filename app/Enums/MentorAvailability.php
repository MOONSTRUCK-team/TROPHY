<?php

namespace App\Enums;

enum MentorAvailability: string
{
    case Available = 'available';
    case Limited = 'limited';
    case NotAcceptingRequests = 'not_accepting_requests';

    public function acceptsRequests(): bool
    {
        return $this !== self::NotAcceptingRequests;
    }

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Limited => 'Limited',
            self::NotAcceptingRequests => 'Not accepting requests',
        };
    }
}
