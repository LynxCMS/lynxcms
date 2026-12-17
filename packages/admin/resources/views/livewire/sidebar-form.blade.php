{{-- The Sidebar screen's list: drag a link or section by its handle, or use its buttons. A section can't be dropped into another. --}}
@php($config = "{ handle: '.lynx-sidebar-handle', fallbackOnBody: true, swapThreshold: 0.65, animation: 120, onMove: (event) => ! (event.dragged.hasAttribute('data-sidebar-section') && event.to.hasAttribute('data-sidebar-links')) }")
<form wire:submit="save" class="grid max-w-3xl gap-6" x-data="lynxUnsaved({ save: ['entries', 'hidden', 'labels'] })">
    <ul class="grid gap-2" wire:sort="sort" wire:sort:group="lynx-sidebar" wire:sort:group-id="" wire:sort:config="{{ $config }}" aria-label="{{ __('lynx-admin::sidebar.list') }}">
        @foreach ($menu as $entry)
            @if (isset($entry['items']))
                @php($key = 'section:'.$entry['key'])
                <li wire:key="{{ $key }}" wire:sort:item="{{ $key }}" data-sidebar-section="{{ $entry['key'] }}" class="bg-card rounded-lg border">
                    <div class="flex flex-wrap items-center gap-2 px-2 py-1.5">
                        @include('lynx-admin::livewire.partials.sidebar-handle')
                        <x-lynx-admin::ui.icon :name="$entry['icon'] ?? 'folder'" class="text-muted-foreground size-4 shrink-0" aria-hidden="true" />
                        @if (isset($labels[$entry['key']]))
                            <div class="min-w-32 flex-1">
                                <x-lynx-admin::ui.input wire:model="labels.{{ $entry['key'] }}" maxlength="{{ \LynxCms\Admin\Sidebar\SaveSidebar::MAX_LABEL }}" class="h-8 max-w-64" aria-label="{{ __('lynx-admin::sidebar.section.name') }}" />
                                @error('labels.'.$entry['key']) <p role="alert" data-error-for="labels.{{ $entry['key'] }}" class="text-destructive mt-1 text-sm">{{ $message }}</p> @enderror
                            </div>
                        @else
                            <span class="min-w-0 flex-1 truncate text-sm font-semibold">{{ $entry['label'] }}</span>
                        @endif
                        @include('lynx-admin::livewire.partials.sidebar-steps', ['label' => $entry['label'], 'isFirst' => $loop->first, 'isLast' => $loop->last])
                        @if (isset($labels[$entry['key']]))
                            <x-lynx-admin::ui.button type="button" variant="ghost" size="icon-sm" wire:click="removeSection({{ Js::from($entry['key']) }})" aria-label="{{ __('lynx-admin::sidebar.section.remove', ['section' => $entry['label']]) }}" title="{{ __('lynx-admin::sidebar.section.remove_help') }}"><x-lucide-trash-2 aria-hidden="true" /></x-lynx-admin::ui.button>
                        @endif
                    </div>
                    <ul class="grid min-h-10 gap-1 border-t p-2 ps-8" data-sidebar-links wire:sort="sort" wire:sort:group="lynx-sidebar" wire:sort:group-id="{{ $entry['key'] }}" wire:sort:config="{{ $config }}" aria-label="{{ $entry['label'] }}">
                        @foreach ($entry['items'] as $item)
                            @include('lynx-admin::livewire.partials.sidebar-link', ['section' => $entry['key'], 'isFirst' => $loop->first, 'isLast' => $loop->last])
                        @endforeach
                    </ul>
                </li>
            @else
                @include('lynx-admin::livewire.partials.sidebar-link', ['item' => $entry, 'section' => '', 'isFirst' => $loop->first, 'isLast' => $loop->last])
            @endif
        @endforeach
    </ul>

    <div class="grid gap-1">
        <label for="sidebar-new-section" class="text-sm font-medium">{{ __('lynx-admin::sidebar.section.new') }}</label>
        <div class="flex flex-wrap gap-2">
            <x-lynx-admin::ui.input id="sidebar-new-section" wire:model="newSection" wire:keydown.enter.prevent="addSection" maxlength="{{ \LynxCms\Admin\Sidebar\SaveSidebar::MAX_LABEL }}" class="max-w-64" />
            <x-lynx-admin::ui.button type="button" variant="outline" wire:click="addSection"><x-lucide-plus aria-hidden="true" /> {{ __('lynx-admin::sidebar.section.add') }}</x-lynx-admin::ui.button>
        </div>
        @error('newSection') <p role="alert" data-error-for="newSection" class="text-destructive text-sm">{{ $message }}</p> @enderror
    </div>

    @error('entries') <p role="alert" data-error-for="entries" class="text-destructive text-sm">{{ $message }}</p> @enderror
    <div class="flex flex-wrap gap-3">
        <x-lynx-admin::ui.button type="submit" data-lynx-save>{{ __('lynx-admin::sidebar.save') }}</x-lynx-admin::ui.button>
        @if ($isArranged)
            <x-lynx-admin::ui.button type="button" variant="outline" wire:click="restore" wire:confirm="{{ __('lynx-admin::sidebar.restore_confirm') }}">{{ __('lynx-admin::sidebar.restore') }}</x-lynx-admin::ui.button>
        @endif
    </div>
    <x-lynx-admin::unsaved-bar />
</form>
