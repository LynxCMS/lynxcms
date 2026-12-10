{{--
    The kind's own settings, from its settings schema in words (SettingLabels), then its formatters
    as switches, on the Settings tab. A repeater's or matrix's limits are on their own tab
    (EditsItemDisplay). FieldFormTabs leaves the tab out when there is nothing to show. Modules add
    views under each setting through AdminSlots::FIELD_SETTING.
--}}
@php
    $shown = $hasItemBuilder ? array_diff_key($definitions, array_flip(\LynxCms\Admin\Livewire\FieldForm::ITEM_DISPLAY_SETTINGS)) : $definitions;
    $labels = app(\LynxCms\Admin\Editor\SettingLabels::class);
    $settingViews = app(\LynxCms\Admin\AdminSlots::class)->viewsOf(\LynxCms\Admin\AdminSlots::FIELD_SETTING);
@endphp
@if ($shown !== [] || $availableFormatters !== [])
    <section class="grid gap-5" aria-labelledby="field-settings">
        <h2 id="field-settings" class="text-base font-semibold">{{ $kind['label'] }}</h2>
        @foreach ($shown as $setting => $definition)
            @php($words = $labels->for($setting, $definition, $type))
            <div class="grid gap-1.5" wire:key="setting-{{ $type }}-{{ $setting }}">
                @if ($type === 'choice' && $setting === 'options')
                    <span class="text-sm font-medium">{{ __('lynx-admin::fields.settings.options') }}</span>
                    <x-lynx-admin::choices-editor model="settings.options" :disabled="! $canEdit" defaultable multiple-model="settings.multiple" />
                    <p class="lynx-field-help">{{ __('lynx-admin::fields.settings.options_help') }}</p>
                @elseif ($definition['type'] === 'array' && $definition['format'] === \LynxCms\Core\Fields\SettingFormats::TEMPLATE)
                    <x-lynx-admin::template-chooser :model="'settings.'.$setting" :options="$templateOptions" :legend="$words['label']" :hint="$words['hint']" />
                @elseif ($definition['type'] === 'array' && $words['options'] !== [])
                    {{-- A rich text field's tools only matter while it is rich text. --}}
                    <fieldset class="grid gap-1.5" @if ($type === 'textarea' && $setting === 'tools') x-show="$wire.settings.format === 'html'" @endif>
                        <legend class="text-sm font-medium">{{ $words['label'] }}</legend>
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($words['options'] as $value => $word)
                                <label class="flex cursor-pointer items-center gap-2 text-sm">
                                    <input class="blat-checkbox" type="checkbox" value="{{ $value }}" wire:model="settings.{{ $setting }}" data-setting-{{ $setting }}="{{ $value }}" @disabled(! $canEdit)>
                                    {{ $word }}
                                </label>
                            @endforeach
                        </div>
                        @if ($words['hint'] !== '')<p class="lynx-field-help">{{ $words['hint'] }}</p>@endif
                    </fieldset>
                @elseif ($definition['type'] === 'boolean')
                    <label class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 text-sm">
                        <input class="blat-checkbox mt-0.5" id="setting-{{ $setting }}" type="checkbox" wire:model="settings.{{ $setting }}">
                        <span class="grid gap-0.5"><span class="font-medium">{{ $words['label'] }}</span>@if ($words['hint'] !== '')<span class="text-muted-foreground">{{ $words['hint'] }}</span>@endif</span>
                    </label>
                @else
                    <label for="setting-{{ $setting }}" class="text-sm font-medium">{{ $words['label'] }}</label>
                    <div class="flex max-w-md items-center gap-2">
                        @if ($words['options'] !== [])
                            <select id="setting-{{ $setting }}" class="blat-select" wire:model="settings.{{ $setting }}">
                                <option value="">{{ __('lynx-admin::fields.settings.default') }}</option>
                                @foreach ($words['options'] as $value => $word)
                                    <option value="{{ $value }}">{{ $word }}</option>
                                @endforeach
                            </select>
                        @else
                            <input id="setting-{{ $setting }}" type="{{ in_array($definition['type'], ['integer', 'number'], true) ? 'number' : 'text' }}" class="blat-input" wire:model="settings.{{ $setting }}" @error('settings.'.$setting) aria-invalid="true" @enderror>
                        @endif
                        @if ($words['unit'] !== '')<span class="text-muted-foreground text-sm">{{ $words['unit'] }}</span>@endif
                    </div>
                    @if ($words['hint'] !== '')<p class="lynx-field-help">{{ $words['hint'] }}</p>@endif
                @endif
                @error('settings.'.$setting) <p data-error-for="{{ 'settings.'.$setting }}" role="alert" class="text-destructive text-sm">{{ $message }}</p> @enderror
                @foreach ($settingViews as $settingView)
                    @include($settingView, ['field' => $field, 'setting' => $setting, 'type' => $type])
                @endforeach
            </div>
        @endforeach

        @if ($availableFormatters !== [])
            <div class="grid gap-1.5">
                <span class="text-sm font-medium">{{ __('lynx-admin::fields.settings.when_shown') }}</span>
                {{-- The ones on first, in the order they run, by dragging; then the rest. --}}
                <ul class="divide-y overflow-hidden rounded-lg border" @if ($canEdit) wire:sort="sortFormatter" @endif>
                    @foreach ([...$formatters, ...array_keys(array_diff_key($availableFormatters, array_flip($formatters)))] as $formatter)
                        @php($isOn = in_array($formatter, $formatters, true))
                        <li wire:key="formatter-{{ $formatter }}" @if ($isOn) wire:sort:item="{{ $formatter }}" @endif class="flex items-start gap-3 px-3 py-2.5 text-sm" data-formatter="{{ $formatter }}">
                            <input type="checkbox" class="blat-checkbox mt-0.5" id="formatter-{{ $formatter }}" @checked($isOn) wire:click="toggleFormatter({{ Js::from($formatter) }})">
                            <label for="formatter-{{ $formatter }}" class="grid flex-1 cursor-pointer gap-0.5">
                                <span class="font-medium">{{ $labels->formatter($formatter) }}</span>
                                <span class="text-muted-foreground">{{ $availableFormatters[$formatter] ?? __('lynx-admin::fields.settings.not_installed') }}</span>
                            </label>
                            @if ($isOn && count($formatters) > 1 && $canEdit)<span wire:sort:handle class="text-muted-foreground cursor-grab select-none" title="{{ __('lynx-admin::fields.settings.drag') }}" aria-hidden="true"><x-lucide-grip-vertical class="size-4" /></span>@endif
                        </li>
                    @endforeach
                </ul>
                <p class="lynx-field-help">{{ __('lynx-admin::fields.settings.formatters_help') }}</p>
                @error('settings.formatters') <p data-error-for="settings.formatters" role="alert" class="text-destructive text-sm">{{ $message }}</p> @enderror
            </div>
        @endif
    </section>
@endif
