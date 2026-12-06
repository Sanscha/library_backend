@php
    $currentValue = (string) ($value ?? '');
    $allOptionLabel = $allLabel ?? ($placeholder ?? 'All');
    $selectedLabel = $allOptionLabel;
    foreach ($options as $opt) {
        if ((string) $opt['value'] === $currentValue && $currentValue !== '') {
            $selectedLabel = $opt['label'];
            break;
        }
    }
@endphp
<div class="searchable-select {{ $class ?? '' }}" data-autosubmit="{{ ($autosubmit ?? true) ? 'true' : 'false' }}">
    <input type="hidden" name="{{ $name }}" value="{{ $currentValue }}">
    <button type="button" class="searchable-select-trigger">
        <span class="searchable-select-label">{{ $selectedLabel }}</span>
        <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="flex-shrink:0; color:var(--text-muted);"><path d="M6 9l6 6 6-6"/></svg>
    </button>
    <div class="searchable-select-menu">
        <div class="searchable-select-search-wrap">
            <input type="text" class="searchable-select-search" placeholder="{{ $searchPlaceholder ?? 'Search...' }}">
        </div>
        <div class="searchable-select-options">
            @if(!($hideAllOption ?? false))
                <button type="button"
                    class="searchable-select-option {{ $currentValue === '' ? 'selected' : '' }}"
                    data-value=""
                    data-label="{{ $allOptionLabel }}"
                    data-search="{{ $allOptionLabel }}">
                    <span>{{ $allOptionLabel }}</span>
                </button>
            @endif
            @foreach($options as $opt)
                <button type="button"
                    class="searchable-select-option {{ (string) $opt['value'] === $currentValue && $currentValue !== '' ? 'selected' : '' }}"
                    data-value="{{ $opt['value'] }}"
                    data-label="{{ $opt['label'] }}"
                    data-search="{{ $opt['search'] ?? $opt['label'] }}">
                    <span>{{ $opt['label'] }}</span>
                </button>
            @endforeach
            <div class="searchable-select-empty">No matching results</div>
        </div>
    </div>
</div>
