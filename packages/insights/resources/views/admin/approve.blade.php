{{-- Approve, under review. With database backups and the setting "ask", it asks first whether to back up, naming the latest backup. --}}
@if ($backups?->asks())
    @php($latest = $backups->latest())
    @php($recent = $backups->recent())
    <x-lynx-admin::ui.dialog wire:key="backup-question-{{ $insight->id }}" data-backup-question="{{ $insight->id }}">
        <x-lynx-admin::ui.dialog-trigger>
            <x-lynx-admin::ui.button type="button" data-insight-approve>{{ __('lynx-insights::admin.approve') }}</x-lynx-admin::ui.button>
        </x-lynx-admin::ui.dialog-trigger>
        <x-lynx-admin::ui.dialog-content class="sm:max-w-lg">
            <x-lynx-admin::ui.dialog-header>
                <x-lynx-admin::ui.dialog-title>{{ trans_choice('lynx-insights::admin.backup.question', $count, ['count' => \LynxCms\Core\Support\LocalizedNumber::format($count)]) }}</x-lynx-admin::ui.dialog-title>
                <x-lynx-admin::ui.dialog-description>
                    @if ($recent !== null)
                        <span data-backup-reuse="{{ $recent->id }}">{{ __('lynx-insights::admin.backup.reuse', ['id' => $recent->id, 'age' => \Illuminate\Support\Carbon::instance($recent->createdAt)->diffForHumans()]) }}</span>
                    @elseif ($latest !== null)
                        <span data-backup-latest="{{ $latest->id }}">{{ __('lynx-insights::admin.backup.latest', ['id' => $latest->id, 'age' => \Illuminate\Support\Carbon::instance($latest->createdAt)->diffForHumans()]) }}</span>
                    @else
                        {{ __('lynx-insights::admin.backup.first') }}
                    @endif
                </x-lynx-admin::ui.dialog-description>
            </x-lynx-admin::ui.dialog-header>
            <x-lynx-admin::ui.dialog-footer>
                <x-lynx-admin::ui.dialog-close>
                    <x-lynx-admin::ui.button variant="ghost" type="button">{{ __('lynx-insights::admin.backup.cancel') }}</x-lynx-admin::ui.button>
                </x-lynx-admin::ui.dialog-close>
                <x-lynx-admin::ui.button variant="outline" type="button" @click="open = false" wire:click="approve({{ $insight->id }}, false)" data-backup-skip>{{ __('lynx-insights::admin.backup.skip') }}</x-lynx-admin::ui.button>
                <x-lynx-admin::ui.button type="button" @click="open = false" wire:click="approve({{ $insight->id }}, true)" data-backup-approve>{{ __('lynx-insights::admin.backup.approve') }}</x-lynx-admin::ui.button>
            </x-lynx-admin::ui.dialog-footer>
        </x-lynx-admin::ui.dialog-content>
    </x-lynx-admin::ui.dialog>
@else
    <x-lynx-admin::ui.button type="button" wire:click="approve({{ $insight->id }})" data-insight-approve>{{ __('lynx-insights::admin.approve') }}</x-lynx-admin::ui.button>
@endif
