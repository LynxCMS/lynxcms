{{-- Lynx's home panel of what waits for someone (HomeScreen::attention(), key "attention"), or one line when nothing does. --}}
@php($lists = app(\LynxCms\Admin\Home\HomeScreen::class)->attentionLists())
@if ($lists === [])
    <p class="text-muted-foreground flex items-center gap-2 text-sm" data-home-panel="attention" data-home-attention-clear>
        <x-lynx-admin::ui.icon name="circle-check" class="size-4 shrink-0" aria-hidden="true" />
        {{ __('lynx-admin::home.attention.clear') }}
    </p>
@else
    <x-lynx-admin::home.section id="home-attention" data-home-panel="attention" icon="bell" :title="__('lynx-admin::home.attention.title')">
        @foreach ($lists as $list)
            @foreach ($list['items'] as $item)
                <x-lynx-admin::home.row :url="$item->url" :title="$item->title" data-home-attention="{{ $list['key'] }}">
                    {{ $item->detail }}
                    @if ($item->badge !== null)
                        <x-lynx-admin::ui.badge tone="danger" class="ms-1 align-middle">{{ $item->badge }}</x-lynx-admin::ui.badge>
                    @endif
                    @if ($item->aside !== null)
                        <x-slot:aside><span @if ($item->asideTitle !== null) title="{{ $item->asideTitle }}" @endif>{{ $item->aside }}</span></x-slot:aside>
                    @endif
                </x-lynx-admin::home.row>
            @endforeach
            @if ($list['url'] !== null && $list['more'] !== null)
                <li class="border-b py-2.5">
                    <a href="{{ $list['url'] }}" class="text-muted-foreground hover:text-foreground focus-visible:ring-ring/50 rounded-sm text-sm underline underline-offset-4 outline-none focus-visible:ring-[3px]" data-home-attention-more="{{ $list['key'] }}">{{ $list['more'] }}</a>
                </li>
            @endif
        @endforeach
    </x-lynx-admin::home.section>
@endif
