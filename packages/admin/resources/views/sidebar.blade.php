{{-- Settings > Sidebar (ADR-0169): the order, sections and hidden links of the admin's sidebar. --}}
<x-lynx-admin::layout :title="__('lynx-admin::sidebar.title')">
    <x-lynx-admin::ui.page-header :title="__('lynx-admin::sidebar.title')" :description="__('lynx-admin::sidebar.description')" class="mb-6 [&_h1]:text-2xl [&_h1]:font-semibold" />
    <livewire:lynx-admin.sidebar-form />
</x-lynx-admin::layout>
