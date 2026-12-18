<div class="space-y-6" x-data="lynxUnsaved({}, { values: 'original' })" x-on:keydown.window.cmd.s="saveShortcut($event)" x-on:keydown.window.ctrl.s="saveShortcut($event)"
     @if (app(\LynxCms\Admin\AdminAccess::class)->allows('pages.edit', $page)) wire:poll.60s="renewEditLock" @endif>
    <x-lynx-admin::ui.breadcrumb :aria-label="__('lynx-admin::shell.ui.parent_pages')">
        <x-lynx-admin::ui.breadcrumb-list>
            <x-lynx-admin::ui.breadcrumb-item><x-lynx-admin::ui.breadcrumb-link :href="route('lynx.admin.pages')">{{ __('lynx-admin::pages.title') }}</x-lynx-admin::ui.breadcrumb-link></x-lynx-admin::ui.breadcrumb-item>
            @foreach ($ancestors as $ancestor)
                <x-lynx-admin::ui.breadcrumb-separator />
                <x-lynx-admin::ui.breadcrumb-item><x-lynx-admin::ui.breadcrumb-link :href="route('lynx.admin.pages.edit', $ancestor['id'])">{{ $ancestor['title'] }}</x-lynx-admin::ui.breadcrumb-link></x-lynx-admin::ui.breadcrumb-item>
            @endforeach
        </x-lynx-admin::ui.breadcrumb-list>
    </x-lynx-admin::ui.breadcrumb>

    @include('lynx-admin::livewire.partials.editor-header')

    @if ($error)
        <p role="alert" class="text-destructive mt-1 text-sm">{{ $error }}</p>
    @endif

    @foreach (['page', 'id'] as $key)
        @error($key) <p data-error-for="{{ $key }}" role="alert" class="text-destructive mt-1 text-sm">{{ $message }}</p> @enderror
    @endforeach

    @error('conflict')
        {{-- Someone else saved after this form was loaded; the edits below are still in the form (ADR-0171). --}}
        <x-lynx-admin::ui.card role="alert" class="flex flex-wrap items-center justify-between gap-4 p-4">
            <p class="text-sm text-destructive">{{ $message }}</p>
            <div class="flex flex-wrap gap-2">
                <x-lynx-admin::ui.button type="button" wire:click="reloadKeepingEdits">{{ __('lynx-admin::editor.reload_keep') }}</x-lynx-admin::ui.button>
                <x-lynx-admin::ui.button variant="outline" type="button" wire:click="reload">{{ __('lynx-admin::editor.reload') }}</x-lynx-admin::ui.button>
            </div>
        </x-lynx-admin::ui.card>
    @enderror

    @if ($changedByOthers !== [])
        <x-lynx-admin::ui.alert tone="warning" role="status" data-changed-by-others>
            <x-lucide-git-merge aria-hidden="true" />
            <x-lynx-admin::ui.alert-description>
                {{ __('lynx-admin::editor.changed_by_others', ['fields' => collect($changedByOthers)->map(fn ($name) => lynx()->templates->fields((string) $page->template()->name)->get($name)?->label() ?? $name)->implode(', ')]) }}
            </x-lynx-admin::ui.alert-description>
        </x-lynx-admin::ui.alert>
    @endif

    @if ($draftConflicts !== [])
        {{-- Publishing the draft would replace values the live page changed since the draft started (ADR-0171). --}}
        <x-lynx-admin::ui.card role="alert" class="space-y-3 p-4" data-draft-conflicts>
            <p class="text-sm"><strong>{{ __('lynx-admin::editor.draft_conflicts_title') }}</strong> {{ __('lynx-admin::editor.draft_conflicts_description') }}</p>
            <ul class="list-disc ps-5 text-sm">
                @foreach ($this->draftConflictLabels() as $label)
                    <li>{{ $label }}</li>
                @endforeach
            </ul>
            <div class="flex flex-wrap gap-2">
                <x-lynx-admin::ui.button type="button" wire:click="keepLiveValues">{{ __('lynx-admin::editor.keep_live_values') }}</x-lynx-admin::ui.button>
                <x-lynx-admin::ui.button variant="outline" type="button" wire:click="publishDraftAnyway">{{ __('lynx-admin::editor.publish_draft_anyway') }}</x-lynx-admin::ui.button>
            </div>
        </x-lynx-admin::ui.card>
    @endif

    @if ($page->hasStatus(\LynxCms\Core\Pages\PageStatus::LOCKED))
        <x-lynx-admin::ui.card role="status" class="flex flex-wrap items-center justify-between gap-4 p-4">
            <p class="text-sm"><strong>{{ __('lynx-admin::editor.locked_title') }}</strong> {{ __('lynx-admin::editor.locked_description') }}</p>
            @if ($canUnlock) <x-lynx-admin::ui.button variant="outline" type="button" wire:click="unlock">{{ __('lynx-admin::editor.unlock') }}</x-lynx-admin::ui.button> @endif
        </x-lynx-admin::ui.card>
    @endif

    @if ($editedBy)
        {{-- Someone else holds the edit lock (ADR-0037); the poll above picks it up when they leave. --}}
        <x-lynx-admin::ui.alert tone="warning" role="status">
            <x-lucide-user-pen aria-hidden="true" />
            <x-lynx-admin::ui.alert-description class="flex flex-wrap items-center gap-3">
                <span>{{ __('lynx-admin::editor.edited_by', ['name' => $editedBy, 'time' => $editedUntil]) }}</span>
                @if ($canTakeOver)
                    <x-lynx-admin::ui.button variant="outline" size="sm" wire:click="takeOverEditLock">{{ __('lynx-admin::editor.take_over') }}</x-lynx-admin::ui.button>
                @endif
            </x-lynx-admin::ui.alert-description>
        </x-lynx-admin::ui.alert>
    @elseif (! $canEdit)
        <p role="status" class="bg-card text-card-foreground rounded-xl border shadow-sm p-4 text-sm">{{ __('lynx-admin::editor.view_only') }}</p>
    @endif

    {{-- The server decides the section; the key re-creates the tabs when it changes. --}}
    <x-lynx-admin::ui.tabs :value="$tab" wire:key="editor-sections-{{ $tab }}">
        <x-lynx-admin::ui.tabs-list variant="underline" aria-label="{{ __('lynx-admin::editor.sections') }}" data-shortcut-tabs>
            {{-- Content and the template's own tabs hold fields; a dot marks one with an error. --}}
            @php($errorTabs = collect($errors->keys())->filter(fn ($key) => str_starts_with($key, 'values.'))->map(fn ($key) => $layout->tabOf(explode('.', $key)[1] ?? ''))->unique()->all())
            {{-- Then the tabs modules add for this page (EditorTabs). --}}
            @foreach (collect($layout->tabs())->mapWithKeys(fn ($t) => [$t->key => $t->key === \LynxCms\Core\Templates\Layout\LayoutTab::CONTENT ? __('lynx-admin::editor.content') : $t->label->forTemplate((string) $page->template()->name)])->all() + ($hasStrings ? ['texts' => __('lynx-admin::editor.tab_texts')] : []) + array_map(fn ($t) => __($t['label']), $moduleTabs) + ['references' => __('lynx-admin::editor.tab_references'), 'settings' => __('lynx-admin::editor.tab_settings')] as $value => $label)
                <x-lynx-admin::ui.tabs-trigger :value="$value" :panel="false" wire:click="$set('tab', {{ Js::from($value) }})">
                    {{ $label }}
                    @if (in_array($value, $errorTabs, true))<span class="bg-destructive size-1.5 rounded-full" aria-label="{{ __('lynx-admin::editor.has_errors') }}"></span>@endif
                </x-lynx-admin::ui.tabs-trigger>
            @endforeach
        </x-lynx-admin::ui.tabs-list>
    </x-lynx-admin::ui.tabs>

    @if ($isReviewing && $isFieldsTab)
        <x-lynx-admin::editor.review :entries="$review" :draft="$hasDraft">
            @if ($hasDraft)
                {{-- Publishing saves any edit not saved yet, then makes the draft live. --}}
                <x-lynx-admin::ui.button type="button" wire:click="publish">{{ __('lynx-admin::editor.publish_draft') }}</x-lynx-admin::ui.button>
            @else
                <x-lynx-admin::ui.button type="button" wire:click="save">{{ __('lynx-admin::editor.save_changes') }}</x-lynx-admin::ui.button>
            @endif
            <x-lynx-admin::ui.button variant="outline" type="button" wire:click="closeReview">{{ __('lynx-admin::editor.keep_editing') }}</x-lynx-admin::ui.button>
        </x-lynx-admin::editor.review>
    @endif

    @if ($tab === 'settings')
        <livewire:lynx-admin.page-settings :page-id="$pageId" :key="'settings-'.$pageId" />
    @elseif ($tab === 'texts' && $hasStrings)
        <livewire:lynx-admin.page-strings :page-id="$pageId" :key="'texts-'.$pageId" />
    @elseif ($tab === 'references' && ! $isFieldsTab)
        <livewire:lynx-admin.page-references-tab :page-id="$pageId" :key="'references-'.$pageId" lazy />
    @elseif (isset($moduleTabs[$tab]))
        @livewire($moduleTabs[$tab]['component'], ['pageId' => $pageId], key($tab.'-'.$pageId))
    @elseif ($panel !== null)
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
            <div class="min-w-0">@include('lynx-admin::livewire.partials.editor-layout')</div>
            @include('lynx-admin::livewire.partials.editor-panel')
        </div>
    @else
        @include('lynx-admin::livewire.partials.editor-layout')
    @endif

    {{-- A field address (FieldAddress) opened the editor: show its language, open its item, and scroll to it once. --}}
    @if ($focus !== null)
        <div hidden wire:key="field-focus" data-focus-field="{{ $focus['field'] }}" data-focus-item="{{ $focus['item'] }}" data-focus-language="{{ $focus['language'] }}"
             x-data x-init="$nextTick(() => {
                const focus = $el.dataset;
                if (focus.focusLanguage) window.dispatchEvent(new CustomEvent('lynx-editor-language', { detail: focus.focusLanguage }));
                if (focus.focusItem) window.dispatchEvent(new CustomEvent('lynx-open-item', { detail: focus.focusItem }));
                $nextTick(() => {
                    const field = document.querySelector('[data-field=&quot;' + CSS.escape(focus.focusField) + '&quot;]');
                    const target = (focus.focusItem && field?.querySelector('[data-item-key=&quot;' + CSS.escape(focus.focusItem) + '&quot;]')) || field;
                    target?.scrollIntoView({ block: 'center' });
                    target?.querySelector('input:not([type=hidden]), textarea, select, [contenteditable=true]')?.focus({ preventScroll: true });
                });
             })"></div>
    @endif
    <x-lynx-admin::unsaved-bar />
</div>
