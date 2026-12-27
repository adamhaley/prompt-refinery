@php
    $maxPreviewBytes = 100 * 1024;

    $codeMimeTypes = ['application/javascript', 'application/xml', 'application/x-yaml', 'application/yaml', 'application/x-sh', 'application/sql'];

    $formatBytes = function (?int $bytes): string {
        $bytes ??= 0;
        $units = ['B', 'KB', 'MB', 'GB'];
        $power = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;

        return $power === 0
            ? $bytes.' B'
            : number_format($bytes / (1024 ** $power), 1).' '.$units[$power];
    };
@endphp

<x-dynamic-component :component="$getEntryWrapperView()" :entry="$entry">
    <div class="flex flex-col gap-4">
        @foreach ($getRecord()->artifacts as $artifact)
            <div class="overflow-hidden rounded-lg border border-gray-200 dark:border-white/10">
                <div class="flex flex-wrap items-center justify-between gap-3 bg-gray-50 px-4 py-3 dark:bg-white/5">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium text-gray-950 dark:text-white">{{ $artifact->filename }}</p>
                        <p class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-gray-500 dark:text-gray-400">
                            <span>{{ $artifact->mime_type }}</span>
                            <span>{{ $formatBytes($artifact->size_bytes) }}</span>
                            @if ($artifact->width && $artifact->height)
                                <span>{{ $artifact->width }}×{{ $artifact->height }}</span>
                            @endif
                            <span class="font-mono" title="{{ $artifact->checksum }}">{{ \Illuminate\Support\Str::limit((string) $artifact->checksum, 12, '') }}</span>
                        </p>
                    </div>

                    <a
                        href="{{ route('artifacts.download', $artifact) }}"
                        class="inline-flex items-center rounded-lg bg-white px-3 py-1.5 text-sm font-semibold text-gray-950 shadow-sm ring-1 ring-gray-950/10 hover:bg-gray-50 dark:bg-white/5 dark:text-white dark:ring-white/20 dark:hover:bg-white/10"
                    >
                        Download
                    </a>
                </div>

                @if ($artifact->isImage())
                    <div class="bg-white p-4 dark:bg-gray-900">
                        <img
                            src="{{ route('artifacts.show', $artifact) }}"
                            alt="{{ $artifact->filename }}"
                            loading="lazy"
                            class="max-h-96 max-w-full rounded"
                        >
                    </div>
                @elseif ($artifact->isText() || in_array($artifact->mime_type, $codeMimeTypes, true))
                    @php
                        $contents = $artifact->contents();
                        $isTruncated = strlen($contents) > $maxPreviewBytes;

                        if ($isTruncated) {
                            $contents = mb_strcut($contents, 0, $maxPreviewBytes);
                        }
                    @endphp

                    <pre class="max-h-96 overflow-auto whitespace-pre-wrap break-words bg-white p-4 font-mono text-xs text-gray-950 dark:bg-gray-900 dark:text-gray-200">{{ $contents }}</pre>

                    @if ($isTruncated)
                        <p class="border-t border-gray-200 px-4 py-2 text-xs text-gray-500 dark:border-white/10 dark:text-gray-400">
                            Preview truncated to the first 100 KB. Download the file to see the full contents.
                        </p>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
</x-dynamic-component>
