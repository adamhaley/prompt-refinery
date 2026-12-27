@if ($runA && $runB)
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        @foreach ([['Run A', $runA], ['Run B', $runB]] as [$heading, $run])
            <div class="rounded-lg border border-gray-200 p-4 dark:border-white/10">
                <h3 class="mb-3 text-sm font-semibold">{{ $heading }}</h3>
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <dt class="text-gray-500">Adapter</dt>
                    <dd>{{ $run->adapter?->name ?? '—' }}</dd>
                    <dt class="text-gray-500">Model</dt>
                    <dd>{{ $run->model ?? '—' }}</dd>
                    <dt class="text-gray-500">Status</dt>
                    <dd>{{ $run->status->label() }}</dd>
                    <dt class="text-gray-500">Latency</dt>
                    <dd>{{ $run->latency_ms !== null ? $run->latency_ms.' ms' : '—' }}</dd>
                    <dt class="text-gray-500">Input Tokens</dt>
                    <dd>{{ $run->token_usage_input !== null ? number_format($run->token_usage_input) : '—' }}</dd>
                    <dt class="text-gray-500">Output Tokens</dt>
                    <dd>{{ $run->token_usage_output !== null ? number_format($run->token_usage_output) : '—' }}</dd>
                    <dt class="text-gray-500">Est. Cost</dt>
                    <dd>{{ $run->estimated_cost !== null ? '$'.number_format((float) $run->estimated_cost, 6) : '—' }}</dd>
                    <dt class="text-gray-500">Artifacts</dt>
                    <dd>{{ $run->artifacts->count() }}</dd>
                </dl>
                <h4 class="mb-1 mt-4 text-sm font-semibold">Normalized Output</h4>
                <div class="whitespace-pre-wrap text-sm">{{ $run->normalized_output ?? '—' }}</div>
            </div>
        @endforeach
    </div>
@endif
