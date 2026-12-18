{{-- Lynx's home panel of the next scheduled changes (HomeDefaults, key "upcoming"), only while there are any. --}}
@php
    $upcoming = app(\LynxCms\Admin\Home\HomeOverview::class)->upcoming();
    $hasMore = $upcoming['total'] > \LynxCms\Admin\Home\HomeOverview::LIMIT;
@endphp
@if ($upcoming['entries'] !== [])
    <x-lynx-admin::home.section id="home-upcoming" data-home-panel="upcoming" icon="calendar-clock" :href="route('lynx.admin.pages', ['filter' => 'scheduled'])"
        :title="__('lynx-admin::home.upcoming.title')" :count="$upcoming['total']"
        :see-all-url="$hasMore ? route('lynx.admin.pages', ['filter' => 'scheduled']) : null"
        :see-all-label="$hasMore ? __('lynx-admin::home.see_all', ['count' => $upcoming['total']]) : null">
        @foreach ($upcoming['entries'] as $entry)
            <x-lynx-admin::home.row :url="$entry['url']" :title="$entry['title']" data-home-page="{{ $entry['id'] }}">
                {{ \LynxCms\Admin\Home\ScheduleWording::upcoming($entry['action'], $entry['languages']) }}
                <x-slot:aside><time datetime="{{ $entry['iso'] }}" title="{{ $entry['at'] }}">{{ $entry['date'] }}</time></x-slot:aside>
                <x-slot:aside-below>{{ $entry['when'] }}</x-slot:aside-below>
            </x-lynx-admin::home.row>
        @endforeach
    </x-lynx-admin::home.section>
@endif
