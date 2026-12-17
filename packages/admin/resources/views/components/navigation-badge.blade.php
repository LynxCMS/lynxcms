{{-- The count beside a sidebar link. A screen updates it without a reload: $this->dispatch('lynx-nav-badge', route: '...', value: 3). 0, null and '' hide it. --}}
@props(['item'])
@if ($item['badge'] !== null)
    @php($badge = ($item['badge'])())
    <x-lynx-admin::ui.sidebar-menu-badge
        data-nav-badge="{{ $item['route'] }}"
        x-data="{ value: {{ Js::from($badge) }} }"
        x-on:lynx-nav-badge.window="if ($event.detail.route === {{ Js::from($item['route']) }}) value = $event.detail.value"
        x-show="value !== null && value !== 0 && value !== ''"
        x-text="value"
        @style(['display: none' => $badge === null || $badge === 0 || $badge === ''])
        {{ $attributes }}
    >{{ $badge }}</x-lynx-admin::ui.sidebar-menu-badge>
@endif
