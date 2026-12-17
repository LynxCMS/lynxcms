{{-- One link of the Sidebar screen: its section, its place, and whether the sidebar shows it. --}}
@php($key = $item['route'])
@php($isHidden = in_array($key, $hidden, true))
<li wire:key="{{ $key }}" wire:sort:item="{{ $key }}" data-sidebar-link="{{ $key }}" @if ($isHidden) data-sidebar-hidden @endif class="bg-card flex flex-wrap items-center gap-2 rounded-lg border px-2 py-1.5 text-sm">
    @include('lynx-admin::livewire.partials.sidebar-handle')
    <x-lynx-admin::ui.icon :name="$item['icon'] ?? 'file'" @class(['text-muted-foreground size-4 shrink-0', 'opacity-50' => $isHidden]) aria-hidden="true" />
    <span @class(['min-w-32 flex-1 truncate font-medium', 'text-muted-foreground' => $isHidden])>
        {{ $item['label'] }}
        @if ($isHidden) <x-lynx-admin::ui.badge variant="secondary" class="ms-1">{{ __('lynx-admin::sidebar.hidden') }}</x-lynx-admin::ui.badge> @endif
    </span>
    <div class="ms-auto flex items-center gap-2">
        <select class="blat-select h-8 w-36" wire:change="moveTo({{ Js::from($key) }}, $event.target.value)" aria-label="{{ __('lynx-admin::sidebar.section.of', ['name' => $item['label']]) }}">
            <option value="" @selected($section === '')>{{ __('lynx-admin::sidebar.section.none') }}</option>
            @foreach ($sections as $sectionKey => $sectionLabel)
                <option value="{{ $sectionKey }}" @selected($section === $sectionKey)>{{ $sectionLabel }}</option>
            @endforeach
        </select>
        @include('lynx-admin::livewire.partials.sidebar-steps', ['label' => $item['label']])
        @if ($key === $ownRoute)
            <span class="size-8" aria-hidden="true"></span>
        @else
            <x-lynx-admin::ui.button type="button" variant="ghost" size="icon-sm" wire:click="toggle({{ Js::from($key) }})" aria-label="{{ __($isHidden ? 'lynx-admin::sidebar.show' : 'lynx-admin::sidebar.hide', ['name' => $item['label']]) }}" title="{{ __($isHidden ? 'lynx-admin::sidebar.show' : 'lynx-admin::sidebar.hide', ['name' => $item['label']]) }}">
                <x-lynx-admin::ui.icon :name="$isHidden ? 'eye-off' : 'eye'" aria-hidden="true" />
            </x-lynx-admin::ui.button>
        @endif
    </div>
</li>
