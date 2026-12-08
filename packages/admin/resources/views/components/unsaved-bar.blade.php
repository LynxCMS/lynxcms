{{--
    The unsaved changes bar of an edit screen (js/unsaved.js): floats at the bottom while the form
    has changes, with their count, Discard and a copy of the screen's own save button. Goes inside
    a root with x-data="lynxUnsaved(...)". The screen's save button keeps working as before.
--}}
<div
    data-unsaved-bar
    data-unsaved-one="{{ trans_choice('lynx-admin::unsaved.count', 1) }}"
    data-unsaved-other="{{ trans_choice('lynx-admin::unsaved.count', 2, ['count' => ':count']) }}"
    data-unsaved-leave="{{ __('lynx-admin::unsaved.leave') }}"
    x-cloak
    x-show="count() > 0"
    x-bind:data-unsaved-count="count()"
    class="lynx-unsaved"
>
    <p class="flex items-center gap-2 text-sm" role="status">
        <x-lynx-admin::ui.icon name="circle-alert" class="lynx-unsaved-icon size-5 shrink-0" aria-hidden="true" />
        <span x-text="label()"></span>
    </p>
    <div class="flex gap-2">
        <x-lynx-admin::ui.button type="button" variant="outline" size="sm" data-unsaved-discard x-on:click="discard()">{{ __('lynx-admin::unsaved.discard') }}</x-lynx-admin::ui.button>
        <template x-if="saveButton()">
            <x-lynx-admin::ui.button type="button" size="sm" data-unsaved-save x-on:click="save()" x-text="saveLabel()" />
        </template>
    </div>
</div>
