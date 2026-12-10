{{--
    The builder tab for repeaters and matrices (EditsItemSettings): a matrix's block types as an
    accordion, each opening to its fields; a repeater's fields, or the fields each file of an images
    or files field has (ADR-0160), directly. Fields must exist to be
    listed, so each list can also create one on the spot. How it looks is on the Preview tab.
--}}
<div class="grid max-w-4xl gap-3">
    @error($type === 'matrix' ? 'settings.types' : 'settings.fields') <p data-error-for="{{ $type === 'matrix' ? 'settings.types' : 'settings.fields' }}" role="alert" class="text-destructive text-sm">{{ $message }}</p> @enderror
    @if ($type === 'matrix')
        @include('lynx-admin::livewire.partials.items.types')
    @else
        @include('lynx-admin::livewire.partials.items.subfields', ['list' => 'fields', 'model' => 'itemFields', 'rows' => $itemFields, 'flush' => false])
        @if ($hasItemLimits)
        <div class="mt-3 grid gap-1.5">
            <label for="setting-item-header" class="text-sm font-medium">{{ __('lynx-admin::fields.builder.closed_item') }}</label>
            <input id="setting-item-header" type="text" class="blat-input max-w-md font-mono" wire:model="settings.item_label" autocomplete="off"
                   placeholder="{{ isset($itemFields[0]) ? '{'.$itemFields[0]['name'].'}' : '{field}' }}">
            <p class="lynx-field-help">{{ __('lynx-admin::fields.builder.closed_item_help') }}</p>
            @error('settings.item_label') <p data-error-for="settings.item_label" role="alert" class="text-destructive text-sm">{{ $message }}</p> @enderror
        </div>
        @endif
    @endif
</div>
