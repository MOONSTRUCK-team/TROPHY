@props(['id', 'label', 'options', 'selected' => [], 'name' => null, 'wireModel' => null, 'hint' => null, 'error' => null, 'emptyMessage' => 'No categories available yet.'])
@php($selected = array_map('strval', (array) $selected))
<div class="multi-select-field">
    <span id="{{ $id }}-label" class="multi-select-label">{{ $label }}</span>
    @if($hint)<p id="{{ $id }}-hint" class="multi-select-hint">{{ $hint }}</p>@endif
    <details class="multi-select" x-data="{ selected: {{ $wireModel ? '$wire.entangle('.\Illuminate\Support\Js::from($wireModel).')' : \Illuminate\Support\Js::from($selected) }} }"
        @click.outside="$el.open = false"
        @keydown.escape.stop.prevent="$el.open = false; $refs.trigger.focus()">
        <summary id="{{ $id }}" x-ref="trigger" aria-labelledby="{{ $id }}-label {{ $id }}-selection"
            @if($hint || $error) aria-describedby="{{ $hint ? $id.'-hint' : '' }} {{ $error ? $id.'-error' : '' }}" @endif
            @if($error) aria-invalid="true" @endif>
            <span id="{{ $id }}-selection" x-text="selected.length ? selected.length + ' selected' : 'Select options'">{{ count($selected) ? count($selected).' selected' : 'Select options' }}</span>
        </summary>
        <div class="multi-select-options" role="group" aria-labelledby="{{ $id }}-label">
            @forelse($options as $choice)
                @php($choice = (array) $choice)
                <label class="multi-select-option" for="{{ $id }}-option-{{ $choice['id'] }}">
                    <input id="{{ $id }}-option-{{ $choice['id'] }}" type="checkbox" value="{{ $choice['id'] }}" x-model="selected"
                        @if($name) name="{{ $name }}[]" @endif
                        @checked(in_array((string) $choice['id'], $selected, true))>
                    <span>{{ $choice['name'] }}@if(isset($choice['active']) && !$choice['active']) — Unavailable; remove this choice or select an active category.@endif</span>
                </label>
            @empty
                <p class="multi-select-empty">{{ $emptyMessage }}</p>
            @endforelse
        </div>
    </details>
    @if($error)<p id="{{ $id }}-error" class="field-error">{{ $error }}</p>@endif
</div>
