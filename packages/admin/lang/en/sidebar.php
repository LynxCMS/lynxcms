<?php

declare(strict_types=1);

return [
    'title' => 'Sidebar',
    'description' => 'The order, sections and links of the admin\'s sidebar, for everyone. Hiding a link does not close its screen: permissions decide who may open it.',
    'denied' => 'You may not arrange the sidebar.',
    'list' => 'Sidebar',
    'drag' => 'Drag to move',
    'move_up' => 'Move :name up',
    'move_down' => 'Move :name down',
    'hide' => 'Hide :name',
    'show' => 'Show :name',
    'hidden' => 'Hidden',
    'save' => 'Save sidebar',
    'saved' => 'Sidebar saved.',
    'restore' => 'Restore the default',
    'restore_confirm' => 'Restore the default sidebar? Your order, sections and hidden links are removed.',
    'restored' => 'Default sidebar restored.',
    'section' => [
        'new' => 'New section',
        'add' => 'Add section',
        'name' => 'Section name',
        'none' => 'No section',
        'of' => 'Section of :name',
        'links' => 'Links in :section',
        'count' => '{0} No links|{1} :count link|[2,*] :count links',
        'remove' => 'Remove the section :section',
        'remove_help' => 'Its links go back to their default places.',
    ],
];
