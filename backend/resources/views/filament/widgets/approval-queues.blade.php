<x-filament-widgets::widget>
    <x-filament::section heading="Needs attention" icon="heroicon-o-inbox-stack">
        <ul class="divide-y divide-gray-100 dark:divide-white/5 -my-2">
            @foreach ($queues as $q)
                <li>
                    <a href="{{ $q['url'] }}" class="flex items-center justify-between gap-3 py-2.5 group">
                        <span class="text-sm text-gray-700 dark:text-gray-200 group-hover:text-primary-600">{{ __($q['label']) }}</span>
                        @if ($q['count'] > 0)
                            <x-filament::badge :color="$q['tone']">{{ $q['count'] }}</x-filament::badge>
                        @else
                            <span class="text-xs text-gray-400">—</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </x-filament::section>
</x-filament-widgets::widget>
