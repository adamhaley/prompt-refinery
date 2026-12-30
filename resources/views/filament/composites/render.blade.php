@php
    $composite = $getRecord();
    $render = $composite->renderArtifact;
    $layout = $composite->layoutArtifact;
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    <div class="space-y-3">
        @if ($render)
            <img
                src="{{ route('artifacts.show', $render) }}"
                alt="Composite render"
                loading="lazy"
                class="max-h-96 max-w-full rounded border border-gray-200 dark:border-white/10"
            >
        @else
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $composite->isUnfinished() ? 'Not rendered yet.' : 'No render was produced.' }}</p>
        @endif

        @if ($layout)
            <a
                href="{{ route('artifacts.download', $layout) }}"
                class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-gray-950 shadow-sm ring-1 ring-gray-950/10 hover:bg-gray-50 dark:bg-white/5 dark:text-white dark:ring-white/20 dark:hover:bg-white/10"
            >
                {{ $layout->filename }}
            </a>
        @endif
    </div>
</x-dynamic-component>
