@props(['title', 'icon' => 'heroicon-o-signal-slash'])

{{-- Shown instead of a page whose data is not collected for the active PBX host. --}}
<div class="bg-white dark:bg-gray-800 rounded-xl shadow-sm ring-1 ring-gray-950/5 dark:ring-white/10 p-12 text-center">
    <x-dynamic-component :component="$icon" class="w-12 h-12 mx-auto text-gray-200 dark:text-gray-700 mb-4" />
    <h3 class="text-base font-semibold text-gray-600 dark:text-gray-400 mb-2">{{ $title }}</h3>
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('expert-statistics::pbx.expert_statistics.feature_unavailable') }}</p>
    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">{{ __('expert-statistics::pbx.expert_statistics.feature_unavailable_contact') }}</p>
</div>
