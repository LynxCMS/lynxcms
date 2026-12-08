{{--
    Settings > Page cache, in tabs: Overview (what is stored, and clearing), Rules (per template),
    Page parts (fragments) and Web server setup. Tabs switch in the browser and keep their place in the address's
    hash, so a link can open one; Save shows with the Rules tab and submits its form.
--}}
<x-lynx-admin::layout :title="__('lynx-cache::admin.title')">
    @php($tabs = ['overview' => __('lynx-cache::admin.tabs.overview'), 'rules' => __('lynx-cache::admin.tabs.rules'), 'fragments' => __('lynx-cache::admin.tabs.fragments'), 'server' => __('lynx-cache::admin.tabs.server')])
    <div class="grid gap-6" x-data="{ tabs: {{ Js::from(array_keys($tabs)) }}, section: 'overview', fromHash() { const tab = location.hash.slice(1); this.section = this.tabs.includes(tab) ? tab : 'overview' } }"
         x-init="fromHash(); $watch('section', (tab) => history.replaceState(null, '', '#' + tab))" x-on:hashchange.window="fromHash()">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div class="grid gap-1.5">
                <h1 class="text-2xl font-semibold tracking-tight">{{ __('lynx-cache::admin.title') }}</h1>
                <p class="text-muted-foreground max-w-2xl text-sm">{{ __('lynx-cache::admin.intro') }}</p>
            </div>
            <x-lynx-admin::ui.button type="submit" form="cache-rules" data-lynx-save x-show="section === 'rules'" x-cloak>{{ __('lynx-cache::admin.save') }}</x-lynx-admin::ui.button>
        </header>

        <nav class="flex gap-5 overflow-x-auto border-b" aria-label="{{ __('lynx-cache::admin.sections') }}">
            @foreach ($tabs as $tab => $label)
                <button type="button" data-cache-tab="{{ $tab }}" x-on:click="section = @js($tab)"
                        class="text-muted-foreground -mb-px shrink-0 border-b-2 border-transparent pb-2.5 text-sm font-medium whitespace-nowrap hover:text-foreground"
                        x-bind:class="section === @js($tab) && 'border-primary! text-foreground'" x-bind:aria-current="section === @js($tab) ? 'page' : 'false'">{{ $label }}</button>
            @endforeach
        </nav>

        <livewire:lynx-cache.page-cache />
        <div x-show="section === 'fragments'" x-cloak><livewire:lynx-cache.fragments /></div>
    </div>
</x-lynx-admin::layout>
