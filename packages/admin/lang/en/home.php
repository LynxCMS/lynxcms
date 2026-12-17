<?php

declare(strict_types=1);

return [
    'title' => 'Home',
    'welcome' => 'Welcome, :name',
    'welcome_plain' => 'Welcome',
    'today' => 'Today is :date.',
    'stats' => [
        'label' => 'At a glance',
        'pages' => 'Pages',
        'unpublished' => 'Not published',
    ],
    'actions' => [
        'label' => 'Common tasks',
        'new_page' => 'New page',
        'site_texts' => 'Edit site texts',
    ],
    'see_all' => 'See all :count',
    'attention' => [
        'title' => 'Needs attention',
        'clear' => 'Nothing needs attention.',
        'failed' => 'Failed',
        'draft' => 'Draft, not yet live',
        'late' => [
            'publish' => 'Should have been published',
            'unpublish' => 'Should have been unpublished',
            'publish_draft' => 'Draft should have been published',
        ],
        'more' => [
            'overdue' => '{1} See the late change|[2,*] See all :count late changes',
            'drafts' => '{1} See the draft|[2,*] See all :count drafts',
        ],
    ],
    'upcoming' => [
        'title' => 'Coming up',
        'publish' => 'Publishes',
        'unpublish' => 'Unpublishes',
        'publish_draft' => 'Publishes the draft',
        'in' => 'in :language',
    ],
    'recent' => [
        'title' => 'Recent changes',
        'empty' => 'No changes yet.',
        'empty_help' => 'Changes to pages show here, newest first.',
    ],
];
