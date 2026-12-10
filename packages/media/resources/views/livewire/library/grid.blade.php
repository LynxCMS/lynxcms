{{-- The files as tiles: a thumbnail or the extension, the name and the size. A tile opens the file's details. --}}
<ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5 xl:grid-cols-6" aria-label="{{ __('lynx-media::admin.library.files') }}">
    @foreach ($files as $file)
        <li wire:key="file-{{ $file->id }}" class="bg-card overflow-hidden rounded-md border" data-media-file="{{ $file->id }}">
            <button type="button" class="focus-visible:ring-ring block w-full text-start focus-visible:ring-2 focus-visible:outline-none"
                    x-on:click="$dispatch('media-open', { id: {{ $file->id }} })" aria-label="{{ __('lynx-media::admin.library.open', ['file' => $file->name]) }}">
                @if ($file->thumbnail !== null)
                    <img src="{{ $file->thumbnail }}" alt="" class="bg-muted aspect-square w-full object-cover" loading="lazy">
                @else
                    <span class="bg-muted flex aspect-square items-center justify-center text-sm font-medium">{{ $file->extension() }}</span>
                @endif
                <span class="grid gap-0.5 p-2 text-xs">
                    <span class="truncate font-medium" title="{{ $file->name }}">{{ $file->name }}</span>
                    <span class="text-muted-foreground">{{ $file->width !== null ? $file->width.' × '.$file->height.' · ' : '' }}{{ \LynxCms\Core\Support\LocalizedNumber::fileSize($file->bytes) }}</span>
                </span>
            </button>
        </li>
    @endforeach
</ul>
