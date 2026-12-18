<?php

declare(strict_types=1);

namespace LynxCms\Admin\Livewire\Concerns;

use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use LynxCms\Admin\Editor\EditorForm;
use LynxCms\Core\Actions\Pages\DiscardDraft;
use LynxCms\Core\Actions\Pages\PublishDraft;
use LynxCms\Core\Actions\Pages\SaveDraft;

/**
 * The page editor's draft mode (ADR-0039): changes go to the page's draft instead of the live
 * page until the draft is published or discarded. While a draft exists the form shows its values.
 * Draft saves send the draft's revision, so one from another tab is not overwritten, and a publish
 * that meets live changes lists them (ResolvesDraftConflicts, ADR-0171).
 *
 * @internal
 */
trait EditsDraft
{
    #[Locked]
    public bool $hasDraft = false;

    /** The revision of the draft the form was loaded from, 0 without one (ADR-0171). */
    #[Locked]
    public int $draftRevision = 0;

    public function saveDraft(EditorForm $form): void
    {
        $this->status = null;
        $changes = $this->changes($form);

        if ($changes === []) {
            $this->notify(__('lynx-admin::editor.no_changes'), 'warning');

            return;
        }

        lynx()->run(SaveDraft::class, ['page' => $this->pageId, 'values' => $changes, 'expected_revision' => $this->draftRevision]);
        $this->load();
        $this->notify(__('lynx-admin::editor.draft_saved'));
    }

    /** Pending edits go into the draft first, then the draft goes live. False when it met a conflict. */
    public function publishDraft(EditorForm $form): bool
    {
        return $this->publishDraftWith($form, overwrite: false);
    }

    private function publishDraftWith(EditorForm $form, bool $overwrite): bool
    {
        if ($this->changes($form) !== []) {
            $this->saveDraft($form);
        }

        try {
            lynx()->run(PublishDraft::class, ['page' => $this->pageId, 'overwrite' => $overwrite]);
        } catch (ValidationException $exception) {
            $this->draftConflicts = isset($exception->errors()['conflict']) ? $this->conflictsOfDraft($this->page()) : throw $exception;

            return false;
        }

        $this->load();
        $this->notify(__('lynx-admin::editor.draft_published'));
        // The form already shows the published values; the rest of the editor only needs the new revision.
        $this->dispatch('lynx-page-changed', revision: $this->revision);

        return true;
    }

    public function discardDraft(): void
    {
        lynx()->run(DiscardDraft::class, ['page' => $this->pageId]);
        $this->load();
        $this->notify(__('lynx-admin::editor.draft_discarded'));
    }

    /**
     * A module wrote to the page's draft, such as a machine translation (AdminSlots). The form
     * reloads from the draft, then puts back the edits not saved yet, so none is lost.
     */
    #[On('lynx-draft-changed')]
    public function draftChanged(): void
    {
        $unsaved = $this->unsavedEdits();
        $before = $this->original;
        $this->load();
        $this->restoreEdits($unsaved, $before);
    }
}
