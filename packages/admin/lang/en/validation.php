<?php

declare(strict_types=1);

return [
    'logo' => [
        'data_url' => 'Send the logo as a data URL: data:image/png;base64,...',
        'size' => 'The logo may be 1 MB at most.',
        'type' => 'The logo must be a PNG, JPEG, WebP or SVG image.',
    ],
    'icon' => 'Choose an icon from the list.',
    'sidebar' => [
        'unknown' => 'The sidebar has no link [:link]. Links: :links.',
        'repeated' => '[:link] is in the sidebar twice.',
        'repeated_section' => 'The section [:section] is in the sidebar twice.',
        'section_name' => 'Give the section [:section] a name.',
        'own_link' => 'The link to the Sidebar screen can\'t be hidden.',
    ],
    'locale' => [
        'signed_in' => 'Only a signed-in user has an admin language.',
        'not_offered' => 'The admin does not offer the language [:locale].',
    ],
    'account' => '[:email] already has an account.',
];
