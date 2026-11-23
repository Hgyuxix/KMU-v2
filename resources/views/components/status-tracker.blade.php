@props(['steps' => [], 'compact' => false, 'stacked' => false])

@if($steps)
<section class="status-tracker{{ $compact ? ' status-tracker-compact' : '' }}{{ $stacked ? ' status-tracker-stacked' : '' }}" aria-label="Pelacakan status permohonan">
    <ol class="status-tracker-list">
        @foreach($steps as $step)
            <li class="status-tracker-item is-{{ $step['state'] }} is-{{ $step['type'] }}">
                <span class="status-tracker-marker" aria-hidden="true">
                    @if($step['state'] === 'done') ✓
                    @elseif($step['state'] === 'current') ●
                    @elseif($step['state'] === 'rejected') ×
                    @elseif($step['type'] === 'revision') !
                    @elseif($step['type'] === 'resubmission') ↻
                    @else ·
                    @endif
                </span>
                <div class="status-tracker-content">
                    <strong class="status-tracker-label">{{ $step['label'] }}</strong>
                    @if($step['stage'])
                        <span class="status-tracker-meta">{{ $step['stage'] }}</span>
                    @endif
                    @if($step['actor'])
                        <span class="status-tracker-meta">{{ $step['actor'] }}</span>
                    @endif
                    @if($step['at'])
                        <time class="status-tracker-meta" datetime="{{ $step['at']->toIso8601String() }}">
                            {{ $step['at']->timezone(config('app.timezone'))->format('d/m/Y H:i') }}
                        </time>
                    @elseif($step['state'] === 'current')
                        <span class="status-tracker-meta">Sedang diproses</span>
                    @elseif($step['state'] === 'waiting')
                        <span class="status-tracker-meta">Menunggu</span>
                    @endif
                    @if($step['details'])
                        <span class="status-tracker-details">{{ $step['details'] }}</span>
                    @endif
                </div>
            </li>
        @endforeach
    </ol>
</section>
@endif
