{{-- The library's details dialog (MediaDetails): facts, details, Used in and Delete for the file opened. --}}
<div>
    <x-lynx-admin::ui.dialog id="media-details">
        <x-lynx-admin::ui.dialog-content class="max-h-[calc(100vh-2rem)] w-full overflow-y-auto sm:max-w-3xl">
            @if ($file !== null)
                <div class="grid gap-5" data-media-details="{{ $file->id }}" wire:key="details-{{ $file->id }}">
                    <x-lynx-admin::ui.dialog-header>
                        <x-lynx-admin::ui.dialog-title class="truncate pe-8">{{ $file->name }}</x-lynx-admin::ui.dialog-title>
                    </x-lynx-admin::ui.dialog-header>
                    <div class="grid gap-5 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.2fr)]">
                        @include('lynx-media::livewire.library.details-facts')
                        @include('lynx-media::livewire.library.details-form')
                    </div>
                    @include('lynx-media::livewire.library.details-used-in')
                    @if ($canDelete)
                        @include('lynx-media::livewire.library.details-delete')
                    @endif
                </div>
            @endif
        </x-lynx-admin::ui.dialog-content>
    </x-lynx-admin::ui.dialog>
</div>
