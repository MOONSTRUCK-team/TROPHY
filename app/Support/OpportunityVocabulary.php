<?php

namespace App\Support;

class OpportunityVocabulary
{
    public const TYPES = ['funding' => 'Funding opportunity', 'resource' => 'Innovation resource'];

    public const THEMES = ['Artificial Intelligence', 'Blockchain / Web3', 'IoT / Cloud Computing', 'AI / Digital', 'AI / Digital / Industry', 'VR/AR', 'Cybersecurity', 'Agriculture / AgriTech', 'GreenTech / Sustainability', 'Deep Tech / Cross-cutting', 'Entrepreneurship & Business Support', 'Other'];

    public const TAGS = ['EU Funding', 'Public Funding', 'Private Funding / Venture Capital', 'Incubator/Accelerator', 'Mentorship Programme', 'Startup Community', 'Training Programme / Course', 'Digital Platform', 'Investors Network', 'Policy Support Structure', 'Methodology / Toolkit', 'Other'];

    public const REGIONS = ['Europe', 'Portugal', 'Serbia', 'Italy', 'Ireland', 'Spain', 'Not specified'];

    public const AVAILABILITY = ['unverified' => 'Check provider for availability', 'open' => 'Verified open', 'closed' => 'Closed — check for a new call'];

    public static function options(array $values): array
    {
        return array_map(fn ($value) => ['id' => $value, 'name' => $value], $values);
    }
}
