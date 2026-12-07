<?php

declare(strict_types=1);

return [
    'missing' => 'There is no such insight.',
    'closed' => 'This insight was already decided on, or a newer report replaced it.',
    'no_plan' => 'This insight only informs: it has no changes to make.',
    'changed' => 'Page [:page] changed since this report. The next report checks it again.',
    'destructive' => 'This insight\'s plan would delete content, so it can\'t be approved here.',
    'step_ran' => 'This step of the plan already ran, or the insight is not being approved.',
    'not_running' => 'This insight is not running.',
    'no_step' => 'The insight\'s plan has no such step.',
    'no_backups' => 'This site can\'t make database backups, so the approval can\'t back up first.',
    'backup_kept' => 'The backup before this approval was already kept, or the insight is not being approved.',
];
