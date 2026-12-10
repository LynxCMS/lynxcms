{{-- The preview and what the file is: type, size, dimensions, upload date and its address. --}}
<div class="grid content-start gap-3">
    @if ($file->isImage())
        <a href="{{ $file->url }}" target="_blank" rel="noopener" class="bg-muted block overflow-hidden rounded-md" title="{{ __('lynx-media::admin.zoom', ['file' => $file->name]) }}">
            <img src="{{ $file->url }}" alt="" class="max-h-80 w-full object-contain">
        </a>
    @else
        <span class="bg-muted flex aspect-[4/3] items-center justify-center rounded-md text-lg font-medium">{{ $file->extension() }}</span>
    @endif
    <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm">
        <dt class="text-muted-foreground">{{ __('lynx-media::admin.library.type') }}</dt>
        <dd>{{ $file->mime }}</dd>
        <dt class="text-muted-foreground">{{ __('lynx-media::admin.library.size') }}</dt>
        <dd class="tabular-nums">{{ \LynxCms\Core\Support\LocalizedNumber::fileSize($file->bytes) }}</dd>
        @if ($file->width !== null)
            <dt class="text-muted-foreground">{{ __('lynx-media::admin.library.dimensions') }}</dt>
            <dd class="tabular-nums">{{ $file->width }} × {{ $file->height }}</dd>
        @endif
        <dt class="text-muted-foreground">{{ __('lynx-media::admin.library.uploaded') }}</dt>
        <dd><time datetime="{{ $file->uploadedAt->toIso8601String() }}">{{ $file->uploadedAt->locale(app()->getLocale())->isoFormat('LL') }}</time></dd>
    </dl>
    <label class="grid gap-1 text-sm">
        <span class="text-muted-foreground">{{ __('lynx-media::admin.library.address') }}</span>
        <input type="text" class="blat-input font-mono text-xs" value="{{ url($file->url) }}" readonly x-on:focus="$el.select()">
    </label>
</div>
