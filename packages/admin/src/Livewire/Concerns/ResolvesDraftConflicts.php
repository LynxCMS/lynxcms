<?php

declare(strict_types=1);

namespace LynxCms\Admin\Livewire\Concerns;

use Livewire\Attributes\Locked;
use LynxCms\Admin\Editor\EditorForm;
use LynxCms\Core\Actions\Pages\SaveDraft;
use LynxCms\Core\Pages\DraftConflictNames;
use LynxCms\Core\Pages\DraftMerger;
use LynxCms\Core\Pages\Page;

/**
 * The page editor when publishing a draft meets values the live page changed differently since
 * the draft started (ADR-0171): it lists them, down to the item and subfield of a repeater or
 * matrix, and either keeps the live values there in the draft or publishes the draft over them.
 *
 * @internal
 */
trait ResolvesDraftConflicts
{
    /** @var list<array{kind: 'value'|'string', language: string, key: string, path: list<string>}> */
    #[Locked]
    public array $draftConflicts = [];

    /** Saves the live page's values for the conflicts into the draft, so publishing keeps them. */
    public function keepLiveValues(): void
    {
        $page = $this->page();
        $draft = lynx()->pages->draft($page);

        if ($draft instanceof Page) {
            $live = app(DraftMerger::class)->keepLive($page, $draft);
            lynx()->run(SaveDraft::class, ['page' => $this->pageId, ...array_filter($live), 'expected_revision' => $this->draftRevision]);
        }

        $this->load();
        $this->notify(__('lynx-admin::editor.live_values_kept'));
    }

    /** Publishes the draft's values over the live page's for the conflicts. */
    public function publishDraftAnyway(EditorForm $form): void
    {
        $this->publishDraftWith($form, overwrite: true);
    }

    /**
     * The conflicts as people read them: the field's label or the text's key, the item and its
     * subfield, and the language.
     *
     * @return list<string>
     */
    public function draftConflictLabels(): array
    {
        $page = $this->page();
        $draft = lynx()->pages->draft($page);
        $names = app(DraftConflictNames::class);

        return $draft instanceof Page ? array_map(fn (array $conflict): string => $names->describe($page, $draft, $conflict, isReadable: true), $this->draftConflicts) : [];
    }

    /** @return list<array{kind: 'value'|'string', language: string, key: string, path: list<string>}> */
    private function conflictsOfDraft(Page $page): array
    {
        $draft = lynx()->pages->draft($page);

        return $draft === null ? [] : app(DraftMerger::class)->plan($page, $draft)->conflicts;
    }
}
