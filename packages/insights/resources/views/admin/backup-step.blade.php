{{-- The database backup before an approval, listed above its steps: waiting while it is made, done, or failed with its details. --}}
@php($icon = ['done' => 'circle-check', 'failed' => 'circle-x'][$backup['status']] ?? 'clock')
<li class="flex items-start gap-3 px-3 py-2" wire:key="insight-{{ $insight->id }}-step-backup" data-insight-step="backup" data-step-status="{{ $backup['status'] }}">
    <x-lynx-admin::ui.icon :name="$icon" @class(['mt-0.5 size-4 shrink-0', 'text-primary' => $backup['status'] === 'done', 'text-destructive' => $backup['status'] === 'failed', 'text-muted-foreground' => $backup['status'] === 'pending']) aria-hidden="true" />
    <span class="min-w-0 flex-1">
        <span class="font-medium">{{ __('lynx-insights::admin.backup.title') }}</span>
        @if (isset($backup['id']))
            <span class="text-muted-foreground">#{{ $backup['id'] }}</span>
        @endif
        @if (($backup['error'] ?? '') !== '')
            <span class="text-destructive block" data-step-error>{{ $backup['error'] }}</span>
        @endif
    </span>
    <span class="text-muted-foreground flex shrink-0 items-center gap-3">
        @if ($backup['status'] === 'failed')
            @include('lynx-insights::admin.step-details', ['step' => $backup, 'index' => 'backup', 'action' => null, 'title' => __('lynx-insights::admin.backup.title'), 'description' => __('lynx-insights::admin.backup.failed')])
        @endif
        {{ __('lynx-insights::admin.steps.'.$backup['status']) }}
    </span>
</li>
