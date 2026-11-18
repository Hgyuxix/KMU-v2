@props(['steps' => [], 'compact' => false, 'stacked' => false])

@if($steps)
<section
    class="status-tracker{{ $compact ? ' status-tracker-compact' : '' }}{{ $stacked ? ' status-tracker-stacked' : '' }}"
    aria-label="Pelacakan status permohonan"
>
    <ol class="status-tracker-list">
        @foreach($steps as $step)
            <li class="status-tracker-item is-{{ $step['state'] ?? 'waiting' }} is-{{ $step['type'] ?? 'default' }}">
                <span class="status-tracker-marker" aria-hidden="true">
                    @if(($step['state'] ?? null) === 'done') ✓
                    @elseif(($step['state'] ?? null) === 'current') ●
                    @elseif(($step['state'] ?? null) === 'rejected') ×
                    @elseif(($step['type'] ?? null) === 'revision') !
                    @elseif(($step['type'] ?? null) === 'resubmission') ↻
                    @else ·
                    @endif
                </span>
                <div class="status-tracker-content">
                    <strong class="status-tracker-label">{{ $step['label'] ?? '' }}</strong>
                    @if($step['stage'] ?? null)
                        <span class="status-tracker-meta">{{ $step['stage'] }}</span>
                    @endif
                    @if($step['actor'] ?? null)
                        <span class="status-tracker-meta">{{ $step['actor'] }}</span>
                    @endif
                    @if($step['at'] ?? null)
                        <time class="status-tracker-meta" datetime="{{ $step['at']->toIso8601String() }}">
                            {{ $step['at']->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                        </time>
                    @elseif(($step['state'] ?? null) === 'current')
                        <span class="status-tracker-meta">Sedang diproses</span>
                    @elseif(($step['state'] ?? null) === 'waiting')
                        <span class="status-tracker-meta">Menunggu</span>
                    @endif
                    @if($step['details'] ?? null)
                        <span class="status-tracker-details">{{ $step['details'] }}</span>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</section>
@endif
