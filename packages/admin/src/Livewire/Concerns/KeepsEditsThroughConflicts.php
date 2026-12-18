<?php

declare(strict_types=1);

namespace LynxCms\Admin\Livewire\Concerns;

use Livewire\Attributes\Locked;
use LynxCms\Core\Pages\ThreeWayMerge;

/**
 * The page editor after a refused save (ADR-0171): reload the latest version and merge the edits not
 * saved yet into it (ThreeWayMerge), so someone else's changes to other items of a repeater or
 * matrix stay. Where both changed the same value, the editor's edit wins and its field is named.
 * Or reload without the edits.
 *
 * @internal
 */
trait KeepsEditsThroughConflicts
{
    /** @var list<string> fields with unsaved edits that someone else saved meanwhile */
    #[Locked]
    public array $changedByOthers = [];

    /** After a conflict: load the latest version and keep the edits not saved yet. */
    public function reloadKeepingEdits(): void
    {
        $this->resetErrorBag();
        $this->status = null;
        $before = $this->original;
        $unsaved = $this->unsavedEdits();
        $this->load();
        $this->changedByOthers = $this->restoreEdits($unsaved, $before);
    }

    /** After a conflict: load the latest version, dropping the edits that could not be saved. */
    public function reload(): void
    {
        $this->resetErrorBag();
        $this->status = null;
        $this->load();
    }

    /**
     * @return array<string, array<string, mixed>> field => language code => value, for what differs from the loaded form
     */
    protected function unsavedEdits(): array
    {
        $unsaved = [];

        foreach ($this->values as $field => $byLanguage) {
            foreach ($byLanguage as $code => $value) {
                if ($value !== ($this->original[$field][$code] ?? null)) {
                    $unsaved[$field][$code] = $value;
                }
            }
        }

        return $unsaved;
    }

    /**
     * Merges edits into the freshly loaded form.
     *
     * @param  array<string, array<string, mixed>>  $unsaved
     * @param  array<string, array<string, mixed>>  $before  the form's values as loaded before
     * @return list<string> the fields where an edit replaced someone else's change
     */
    protected function restoreEdits(array $unsaved, array $before): array
    {
        $changed = [];

        foreach ($unsaved as $field => $byLanguage) {
            foreach ($byLanguage as $code => $value) {
                $merge = ThreeWayMerge::merge($before[$field][$code] ?? null, $this->original[$field][$code] ?? null, $value, ThreeWayMerge::MINE);
                $this->values[$field][$code] = $merge['value'];

                if ($merge['conflicts'] !== []) {
                    $changed[$field] = $field;
                }
            }
        }

        return array_values($changed);
    }
}
