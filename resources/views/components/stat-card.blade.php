@props(['title' => '', 'value' => '', 'color' => 'indigo', 'formula' => null, 'icon' => null])

@php
    $colors = [
        'indigo'  => ['bg' => 'bg-indigo-50 dark:bg-indigo-900/30',  'text' => 'text-indigo-700 dark:text-indigo-300'],
        'green'   => ['bg' => 'bg-green-50 dark:bg-green-900/30',    'text' => 'text-green-700 dark:text-green-300'],
        'emerald' => ['bg' => 'bg-emerald-50 dark:bg-emerald-900/30','text' => 'text-emerald-700 dark:text-emerald-300'],
        'red'     => ['bg' => 'bg-red-50 dark:bg-red-900/30',        'text' => 'text-red-700 dark:text-red-300'],
        'rose'    => ['bg' => 'bg-rose-50 dark:bg-rose-900/30',      'text' => 'text-rose-700 dark:text-rose-300'],
        'yellow'  => ['bg' => 'bg-yellow-50 dark:bg-yellow-900/30',  'text' => 'text-yellow-700 dark:text-yellow-300'],
        'blue'    => ['bg' => 'bg-blue-50 dark:bg-blue-900/30',      'text' => 'text-blue-700 dark:text-blue-300'],
        'purple'  => ['bg' => 'bg-purple-50 dark:bg-purple-900/30',  'text' => 'text-purple-700 dark:text-purple-300'],
        'amber'   => ['bg' => 'bg-amber-50 dark:bg-amber-900/30',    'text' => 'text-amber-700 dark:text-amber-300'],
        'slate'   => ['bg' => 'bg-slate-50 dark:bg-slate-800/50',    'text' => 'text-slate-700 dark:text-slate-300'],
        'gray'    => ['bg' => 'bg-gray-50 dark:bg-gray-800/50',      'text' => 'text-gray-700 dark:text-gray-300'],
    ];

    $bgClass = $colors[$color]['bg'] ?? $colors['indigo']['bg'];
    $textClass = $colors[$color]['text'] ?? $colors['indigo']['text'];
@endphp

<div class="min-w-0 overflow-hidden p-3.5 sm:p-4 rounded-xl shadow-sm border border-gray-200 dark:border-gray-700
            {{ $bgClass }} transition-colors text-center">
    <p class="text-gray-600 dark:text-gray-400 text-xs sm:text-sm font-medium inline-flex items-center justify-center gap-1.5">
        @if($icon)
            <i data-lucide="{{ $icon }}" class="w-3.5 h-3.5 opacity-75"></i>
        @endif
        <span class="truncate">{{ $title }}</span>
    </p>
    <p class="text-base sm:text-lg font-bold mt-1 leading-tight tabular-nums break-words {{ $textClass }}" title="{{ $value }}">{{ $value }}</p>

    @if($formula)
        <div class="mt-2 pt-2 border-t border-gray-200/50 dark:border-gray-700/50 text-[10px] text-gray-500/80">
            Formula: {{ $formula }}
        </div>
    @endif
</div>
