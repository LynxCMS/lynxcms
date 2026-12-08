{{--
    The unsaved changes bar of an edit screen (js/unsaved.js): floats at the bottom while the form
    has changes, with Discard and a copy of the screen's own save button. Goes inside
    a root with x-data="lynxUnsaved(...)". The screen's save button keeps working as before.
    With config('lynx-admin.unsaved_bar') false, only the leave warning's wording is rendered.
--}}
@if (! config('lynx-admin.unsaved_bar', true))
    <span hidden data-unsaved-leave="{{ __('lynx-admin::unsaved.leave') }}"></span>
@else
<div
    data-unsaved-bar
    data-unsaved-leave="{{ __('lynx-admin::unsaved.leave') }}"
    x-cloak
    x-show="hasChanges()"
    class="lynx-unsaved"
>
    <p class="text-sm" role="status">{{ __('lynx-admin::unsaved.message') }}</p>
    <div class="flex gap-2">
        <x-lynx-admin::ui.button type="button" variant="outline" size="sm" data-unsaved-discard x-on:click="discard()">{{ __('lynx-admin::unsaved.discard') }}</x-lynx-admin::ui.button>
        <template x-if="saveButton()">
            <x-lynx-admin::ui.button type="button" size="sm" data-unsaved-save x-on:click="save()" x-text="saveLabel()" />
        </template>
    </div>
</div>
@endif
