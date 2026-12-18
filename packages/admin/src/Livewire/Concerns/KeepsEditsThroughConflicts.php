<?php

declare(strict_types=1);

namespace LynxCms\Admin\Livewire\Concerns;

use Livewire\Attributes\Locked;

/**
 * The page editor after a refused save (ADR-0171): reload the latest version and put the edits not
 * saved yet back on top, naming the fields someone else changed too, or reload without them.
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
     * Puts edits back into the freshly loaded form.
     *
     * @param  array<string, array<string, mixed>>  $unsaved
     * @param  array<string, array<string, mixed>>  $before  the form's values as loaded before
     * @return list<string> the fields whose loaded values changed under the edits
     */
    protected function restoreEdits(array $unsaved, array $before): array
    {
        $changed = [];

        foreach ($unsaved as $field => $byLanguage) {
            foreach ($byLanguage as $code => $value) {
                if (($before[$field][$code] ?? null) !== ($this->original[$field][$code] ?? null)) {
                    $changed[$field] = $field;
                }

                $this->values[$field][$code] = $value;
            }
        }

        return array_values($changed);
    }
}
