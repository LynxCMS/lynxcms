{{-- The media library screen (MediaLibrary): toolbar, where the folder sits, its folders, its files and the pager. --}}
<div class="space-y-4" data-media-library>
    @include('lynx-media::livewire.library.toolbar')
    @include('lynx-media::livewire.library.trail')

    @if ($isFolderFormOpen)
        @include('lynx-media::livewire.library.folder-form')
    @endif

    @if ($canUpload && ! $isFiltered)
        @include('lynx-media::livewire.partials.media-upload', ['model' => 'uploads', 'multiple' => true, 'shrink' => null, 'isImages' => false])
    @endif
    @error('uploads') <p data-error-for="uploads" role="alert" class="text-destructive text-sm">{{ $message }}</p> @enderror

    @if ($folders !== [])
        <ul class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5" aria-label="{{ __('lynx-media::admin.library.folders') }}">
            @foreach ($folders as $child)
                <li wire:key="folder-{{ $child['id'] }}">
                    <button type="button" wire:click="openFolder({{ $child['id'] }})" data-media-folder="{{ $child['id'] }}"
                            class="bg-card hover:bg-muted/50 focus-visible:ring-ring flex w-full items-center gap-2 rounded-md border px-3 py-2 text-start text-sm focus-visible:ring-2 focus-visible:outline-none">
                        <x-lucide-folder class="text-muted-foreground size-4 shrink-0" aria-hidden="true" />
                        <span class="truncate">{{ $child['name'] }}</span>
                    </button>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($files === [])
        <x-lynx-admin::ui.empty class="border" data-media-empty>
            <x-lynx-admin::ui.empty-header>
                <x-lynx-admin::ui.empty-title>{{ __($isFiltered ? 'lynx-media::admin.library.no_matches' : 'lynx-media::admin.library.empty') }}</x-lynx-admin::ui.empty-title>
            </x-lynx-admin::ui.empty-header>
        </x-lynx-admin::ui.empty>
    @elseif ($view === 'list')
        @include('lynx-media::livewire.library.list')
    @else
        @include('lynx-media::livewire.library.grid')
    @endif

    @if ($lastPage > 1)
        @include('lynx-media::livewire.library.pager')
    @endif
</div>
