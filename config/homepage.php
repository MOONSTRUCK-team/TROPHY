<?php

return [
    'samples_enabled' => true,
    // Fictional fixtures, disabled outside local/testing by HomepagePreview.
    'mentors' => [
        ['id' => 3, 'name' => 'Luka Petrov', 'organization' => 'Northstar Studio', 'expertise' => 'Product & design', 'support' => 'Shape your first product', 'availability' => 'Limited availability', 'request_count' => 12],
        ['id' => 1, 'name' => 'Mila Novak', 'organization' => 'Brightpath Ventures', 'expertise' => 'Business & strategy', 'support' => 'From idea to a clear direction', 'availability' => 'Available for requests', 'request_count' => 34],
        ['id' => 2, 'name' => 'Alex Morgan', 'organization' => 'Fieldwork Labs', 'expertise' => 'Technology & innovation', 'support' => 'Build and validate your solution', 'availability' => 'Available for requests', 'request_count' => 26],
    ],
    'opportunities' => [
        ['id' => 3, 'title' => 'Founder Exchange', 'category' => 'Event', 'description' => 'Meet other early-stage founders and share what you are learning.', 'date' => 'Date to be announced', 'click_count' => 42],
        ['id' => 1, 'title' => 'Ideas into Impact', 'category' => 'Funding', 'description' => 'A sample funding call for teams turning a promising idea into a first prototype.', 'date' => 'Applications opening soon', 'click_count' => 118],
        ['id' => 2, 'title' => 'Launchpad Programme', 'category' => 'Program', 'description' => 'A sample programme to explore your market, test assumptions and grow your team.', 'date' => 'Next cohort coming soon', 'click_count' => 89],
    ],
];
