<?php

declare(strict_types=1);

namespace LynxCms\Admin\Livewire\Concerns;

use Livewire\Attributes\Locked;
use LynxCms\Admin\Editor\EditorForm;
use LynxCms\Core\Actions\Pages\SaveDraft;
use LynxCms\Core\Pages\DraftMerger;
use LynxCms\Core\Pages\Page;

/**
 * The page editor when publishing a draft meets values the live page changed differently since
 * the draft started (ADR-0171): it lists them, and either keeps the live values in the draft or
 * publishes the draft over them.
 *
 * @internal
 */
trait ResolvesDraftConflicts
{
    /** @var list<array{kind: 'value'|'string', language: string, key: string}> */
    #[Locked]
    public array $draftConflicts = [];

    /** Saves the live page's values for the conflicts into the draft, so publishing keeps them. */
    public function keepLiveValues(): void
    {
        $page = $this->page();
        $live = app(DraftMerger::class)->liveValues($page, $this->draftConflicts);
        lynx()->run(SaveDraft::class, ['page' => $this->pageId, ...array_filter($live), 'expected_revision' => $this->draftRevision]);
        $this->load();
        $this->notify(__('lynx-admin::editor.live_values_kept'));
    }

    /** Publishes the draft's values over the live page's for the conflicts. */
    public function publishDraftAnyway(EditorForm $form): void
    {
        $this->publishDraftWith($form, overwrite: true);
    }

    /**
     * The conflicts as people read them: the field's label or the text's key, and the language.
     *
     * @return list<string>
     */
    public function draftConflictLabels(): array
    {
        $fields = lynx()->templates->fields((string) $this->page()->template()->name);

        return array_map(function (array $conflict) use ($fields): string {
            $name = $conflict['kind'] === 'value' ? ($fields->get($conflict['key'])?->label() ?? $conflict['key']) : $conflict['key'];

            return $conflict['language'] === '*' ? $name : $name.' ('.lynx()->languages->get($conflict['language'])->displayName().')';
        }, $this->draftConflicts);
    }

    /** @return list<array{kind: 'value'|'string', language: string, key: string}> */
    private function conflictsOfDraft(Page $page): array
    {
        $draft = lynx()->pages->draft($page);

        return $draft === null ? [] : app(DraftMerger::class)->plan($page, $draft)->conflicts;
    }
}
