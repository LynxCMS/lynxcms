@props(['field', 'languages', 'page' => null, 'input' => null, 'disabled' => false, 'live' => false, 'current' => [], 'required' => null, 'showType' => false, 'cell' => false, 'deferred' => false])
{{-- showType: the field's kind in the admin's language under the label (its type name on hover), for superusers only, and whether it is searchable (ADR-0120).
     cell: a cell of a page editor card, which wraps fields side by side by their width (ADR-0063).
     page: the page edited; under each language, views modules add to the editor.field slot (AdminSlots) get it.
     deferred: a lazy field not opened yet (ADR-0149): closed, its value and input render once it opens. --}}
@php
    $codes = array_keys($field->values);
    $hasError = collect($errors->keys())->contains(fn (string $key): bool => $key === 'values.'.$field->name || str_starts_with($key, 'values.'.$field->name.'.'));
    $isCollapsible = $field->display->isCollapsible();
    $startsClosed = $isCollapsible && $field->startsCollapsed() && ! $hasError;
    // A lazy field that starts open, or holds an error, renders at once.
    $isDeferred = $deferred && $startsClosed;
    $isNarrow = $cell && $field->width < \LynxCms\Core\Templates\EditorSettings::FULL_WIDTH;
    $slotViews = $page instanceof \LynxCms\Core\Pages\Page ? app(\LynxCms\Admin\AdminSlots::class)->viewsFor(\LynxCms\Admin\AdminSlots::EDITOR_FIELD, $page) : [];
    $widthClass = [25 => '@xl:basis-1/4', 33 => '@xl:basis-1/3', 50 => '@xl:basis-1/2', 66 => '@xl:basis-2/3', 75 => '@xl:basis-3/4'][$field->width] ?? '';
@endphp
{{-- BlatUI tabs hold the language shown (tab); double-clicking a tab switches every field. The label sits above the input, so the editor reads top to bottom. --}}
<div data-field="{{ $field->name }}" data-editor="{{ $field->display->value }}" data-collapsed="{{ $startsClosed ? 'true' : 'false' }}" data-width="{{ $field->width }}" data-locked="{{ $field->isLocked ? 'true' : 'false' }}" data-deferred="{{ $isDeferred ? 'true' : 'false' }}" data-restricted="{{ $field->isRestricted ? 'true' : 'false' }}"
     @class(['min-w-0', 'shrink-0 grow-0 basis-full border-b border-border -mb-px' => $cell, $widthClass => $cell, 'border-e -me-px' => $isNarrow])
     x-data="{ open: @js(! $startsClosed) }">
<x-lynx-admin::ui.tabs :value="$codes[0]" class="grid gap-2 p-5"
     x-on:lynx-editor-language.window="if ({{ Js::from($codes) }}.includes($event.detail)) tab = $event.detail">
    <div>
        @if ($isCollapsible)
            <button type="button" id="field-{{ $field->name }}" class="flex items-center gap-1.5 font-medium text-start" x-on:click="open = ! open{{ $isDeferred ? "; if (open) \$wire.openField('".$field->name."')" : '' }}" x-bind:aria-expanded="open" aria-controls="field-{{ $field->name }}-input">
                <x-lynx-admin::ui.icon name="chevron-right" class="text-muted-foreground size-4 shrink-0 transition-transform" x-bind:class="open && 'rotate-90'" aria-hidden="true" />
                @if ($field->icon)<x-lynx-admin::ui.icon :name="$field->icon" data-icon="{{ $field->icon }}" class="text-muted-foreground size-4 shrink-0" aria-hidden="true" />@endif
                <span>{{ $field->label }}@if ($required ?? $field->isRequired)<span class="text-destructive" aria-label="{{ __('lynx-admin::editor.field.required') }}"> *</span>@endif</span>
            </button>
        @else
            <p id="field-{{ $field->name }}" class="flex items-center gap-1.5 font-medium">
                @if ($field->icon)<x-lynx-admin::ui.icon :name="$field->icon" data-icon="{{ $field->icon }}" class="text-muted-foreground size-4 shrink-0" aria-hidden="true" />@endif
                <span>{{ $field->label }}@if ($required ?? $field->isRequired)<span class="text-destructive" aria-label="{{ __('lynx-admin::editor.field.required') }}"> *</span>@endif</span>
            </p>
        @endif
        @if ($field->isLocked)
            <p class="text-muted-foreground text-xs">{{ __('lynx-admin::editor.field.locked') }}</p>
        @elseif ($field->isRestricted)
            <p class="text-muted-foreground text-xs">{{ __('lynx-admin::editor.field.restricted') }}</p>
        @endif
        @if ($showType)
            <p class="text-muted-foreground text-sm"><span title="{{ $field->type }}" data-field-type="{{ $field->type }}">{{ app(\LynxCms\Admin\Editor\FieldKinds::class)->for($field->type)['label'] }}</span>{{ $field->isTranslatable && count($languages) > 1 ? ', '.__('lynx-admin::editor.field.translatable') : '' }}@if ($field->isSearchable), <span data-searchable="{{ $field->field() }}">{{ __('lynx-admin::editor.field.searchable') }}</span>@endif</p>
        @endif
        @if ($field->description)
            <p class="lynx-field-help mt-1">{{ $field->description }}</p>
        @endif
    </div>

    <div class="min-w-0" id="field-{{ $field->name }}-input" aria-labelledby="field-{{ $field->name }}" @if ($isCollapsible) x-show="open" @if ($startsClosed) x-cloak @endif @endif>
        @if ($isDeferred)
            <p class="text-muted-foreground text-sm" role="status">{{ __('lynx-admin::editor.field.loading') }}</p>
        @else
        @if ($field->isTranslatable && count($languages) > 1)
            <x-lynx-admin::ui.tabs-list variant="compact" class="mb-2">
                @foreach ($languages as $language)
                    @php($state = $field->values[$language['code']])
                    <x-lynx-admin::ui.tabs-trigger :value="$language['code']"
                            x-on:dblclick="$dispatch('lynx-editor-language', {{ Js::from($language['code']) }})"
                            :title="$state->isOwn ? __('lynx-admin::editor.field.filled') : ($state->fallsBackTo ? __('lynx-admin::editor.field.falls_back_to', ['language' => $state->fallsBackTo]) : __('lynx-admin::editor.field.empty'))">
                        {{ $language['label'] }}
                        <span aria-hidden="true" @class(['lynx-tab-state', 'is-filled' => $state->isOwn, 'is-fallback' => $state->fallsBackTo !== null])></span>
                    </x-lynx-admin::ui.tabs-trigger>
                @endforeach
            </x-lynx-admin::ui.tabs-list>
        @endif

        @foreach ($field->values as $code => $state)
            <div role="tabpanel" :id="$id('blat-tabpanel', @js($code))" :aria-labelledby="$id('blat-tab', @js($code))" x-show="tab === @js($code)" @if (! $loop->first) x-cloak @endif>
                @if ($input)
                    {{-- The fallback value shows as the placeholder while this language is empty, else the template's placeholder. --}}
                    @include($input, [
                        'field' => $field,
                        'code' => $code,
                        'model' => 'values.'.$field->name.'.'.$code,
                        'placeholder' => $state->fallsBackTo !== null && is_scalar($state->value) ? (string) $state->value : ($field->placeholder ?? ''),
                        'disabled' => $disabled,
                        'live' => $live,
                        'value' => $current[$code] ?? null,
                        'readOnly' => $state->value,
                        'page' => $page,
                    ])
                    @if ($state->fallsBackTo !== null)
                        {{-- A translation hint: the tab's state marker says it already, so it shows only when the editor turns hints on. --}}
                        <p class="lynx-hint text-muted-foreground text-sm mt-1">{{ __('lynx-admin::editor.field.empty_hint', ['language' => $state->fallsBackTo]) }}</p>
                    @endif
                    @if (($field->settings['formatters'] ?? []) !== [] && trim((string) ($current[$code] ?? '')) !== '')
                        {{-- What visitors see: the field's format and formatters (ADR-0031). The value is unsaved input, which core cleans only on save, so it is cleaned here. --}}
                        <details class="mt-2 text-sm">
                            <summary class="cursor-pointer text-muted-foreground">{{ __('lynx-admin::editor.field.preview') }}</summary>
                            <div class="lynx-preview mt-2">{!! app(\LynxCms\Core\Fields\HtmlCleaner::class)->clean(lynx()->formatters()->render(lynx()->fields->get($field->name), $current[$code], $code)) !!}</div>
                        </details>
                    @endif
                @elseif ($state->isOwn)
                    <x-lynx-admin::editor.value :type="$field->type" :value="$state->value" />
                @elseif ($state->fallsBackTo)
                    <p class="lynx-hint text-muted-foreground text-sm mb-1">{{ __('lynx-admin::editor.field.falls_back_read', ['language' => $state->fallsBackTo]) }}</p>
                    <div class="lynx-fallback"><x-lynx-admin::editor.value :type="$field->type" :value="$state->value" /></div>
                @else
                    <p class="text-muted-foreground text-sm">{{ __('lynx-admin::editor.field.empty') }}</p>
                @endif
                @foreach ($slotViews as $slotView)
                    @include($slotView, ['page' => $page, 'field' => $field->name, 'language' => $code, 'isTranslatable' => $field->isTranslatable])
                @endforeach
            </div>
        @endforeach

        @endif

        @if ($field->notes)
            <p class="text-muted-foreground text-xs mt-1">{{ $field->notes }}</p>
        @endif

        @error('values.'.$field->name) <p data-error-for="{{ 'values.'.$field->name }}" role="alert" class="text-destructive mt-1 text-sm">{{ $message }}</p> @enderror
    </div>
</x-lynx-admin::ui.tabs>
</div>
