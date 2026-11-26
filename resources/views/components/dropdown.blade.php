@props(['id', 'label', 'options', 'selected' => null, 'name' => null, 'wireModel' => null, 'hint' => null, 'error' => null, 'emptyMessage' => 'No categories available yet.', 'multiple' => false, 'placeholder' => 'Select an option', 'required' => false, 'autofocus' => false, 'wireLive' => false, 'alpineModel' => null, 'numericValues' => false, 'hideLabel' => false, 'compactClass' => null, 'searchable' => null, 'completionRequired' => false])
@php
    $options = collect($options)->map(fn ($choice) => (array) $choice)->unique('id')->values()->all();
    $searchable = $searchable ?? ($multiple || count($options) >= 8);
    if ($multiple) {
        usort($options, fn ($a, $b) => strnatcasecmp(trim($a['name']), trim($b['name'])));
    }
    $selected = $multiple ? array_map('strval', (array) $selected) : (string) ($selected ?? '');
    if ($numericValues && ! $multiple) {
        $selected = (int) $selected;
    }
    $labels = collect($options)->mapWithKeys(fn ($choice) => [(string) $choice['id'] => $choice['name']])->all();
    $selectionLabel = $multiple ? (count($selected) ? count($selected).' selected' : 'Select options') : ($labels[$selected] ?? $placeholder);
@endphp
{{-- Opt-in local model: selected is exposed by x-modelable; dropdown-change bubbles {id, value}.
     Dispatch dropdown-close with {id} to close that modelled dropdown without moving focus. --}}
<div @class(['multi-select-field', $compactClass])>
    <span id="{{ $id }}-label" @class(['multi-select-label', 'sr-only' => $hideLabel])>{{ $label }}@if($required || $completionRequired)&#160;<x-required-mark />@endif</span>
    @if($hint)<p id="{{ $id }}-hint" class="multi-select-hint">{{ $hint }}</p>@endif
    <details class="multi-select" x-data="{ selected: {{ $wireModel ? '$wire.entangle('.\Illuminate\Support\Js::from($wireModel).')'.($wireLive ? '.live' : '') : \Illuminate\Support\Js::from($selected) }}, labels: {{ \Illuminate\Support\Js::from($labels) }}, query: '',
            matches(label) {
                const normalize = value => String(value).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase().trim();
                return normalize(label).includes(normalize(this.query));
            },
            move(step, target) {
                this.$el.open = true;
                this.$nextTick(() => {
                    const choices = [...this.$el.querySelectorAll('[data-dropdown-choice]')].filter(el => !el.disabled && el.getClientRects().length);
                    const index = choices.indexOf(target);
                    choices[index < 0 ? (step > 0 ? 0 : choices.length - 1) : (index + step + choices.length) % choices.length]?.focus();
                });
            }
        }"
        @if($alpineModel)
            x-modelable="selected" @if($numericValues) x-model.number="{{ $alpineModel }}" @else x-model="{{ $alpineModel }}" @endif
            @dropdown-close.window="if ($event.detail?.id === {{ \Illuminate\Support\Js::from($id) }}) $el.open = false"
        @endif
        @keydown.arrow-down.prevent="move(1, $event.target)"
        @keydown.arrow-up.prevent="move(-1, $event.target)"
        @toggle="if (!$el.open) query = ''"
        @click.outside="$el.open = false"
        @keydown.escape="if ($el.open) { $event.preventDefault(); $event.stopPropagation(); $el.open = false; $refs.trigger.focus(); }">
        <summary id="{{ $id }}" x-ref="trigger" @click="$nextTick(() => { if ($el.closest('details').open) $refs.search?.focus(); })" aria-labelledby="{{ $id }}-label {{ $id }}-selection"
            @unless($multiple) aria-haspopup="listbox" aria-controls="{{ $id }}-options" @endunless
            @if($hint || $error) aria-describedby="{{ $hint ? $id.'-hint' : '' }} {{ $error ? $id.'-error' : '' }}" @endif
            @if($error) aria-invalid="true" @endif @if($autofocus) autofocus @endif>
            <span id="{{ $id }}-selection" x-text="{{ $multiple ? "selected.length ? selected.length + ' selected' : 'Select options'" : 'labels[selected] ?? '.\Illuminate\Support\Js::from($placeholder) }}">{{ $selectionLabel }}</span>
        </summary>
        @unless($multiple)
            <select class="dropdown-native" @if($numericValues) x-model.number="selected" @else x-model="selected" @endif tabindex="-1" aria-hidden="true"
                @if($name) name="{{ $name }}" @endif @if($required) required @endif
                @invalid.prevent="$el.closest('details').open = true; $refs.trigger.focus()">
                @if(!array_key_exists('', $labels))<option value="">{{ $placeholder }}</option>@endif
                @foreach($options as $choice)<option value="{{ $choice['id'] }}" @selected((string) $choice['id'] === (string) $selected)>{{ $choice['name'] }}</option>@endforeach
            </select>
        @endunless
        @if($searchable && count($options))
            <div class="dropdown-search-wrap">
                <label class="sr-only" for="{{ $id }}-search">Search {{ $label }}</label>
                <input id="{{ $id }}-search" type="search" x-ref="search" class="dropdown-search" x-model="query" placeholder="Search options…" autocomplete="off" aria-controls="{{ $id }}-options" @keydown.space.stop @keydown.enter.prevent.stop>

            </div>
        @endif
        <div id="{{ $id }}-options" class="multi-select-options" role="{{ $multiple ? 'group' : 'listbox' }}" aria-labelledby="{{ $id }}-label">
                <p class="multi-select-empty" role="status" x-cloak x-show="!Object.values(labels).some(label => matches(label))">No matching options.</p>
            @forelse($options as $choice)
                @if($multiple)
                <label x-show="matches({{ \Illuminate\Support\Js::from($choice['name']) }})" class="multi-select-option" for="{{ $id }}-option-{{ $choice['id'] }}">
                    <input id="{{ $id }}-option-{{ $choice['id'] }}" type="checkbox" value="{{ $choice['id'] }}" x-model="selected" data-dropdown-choice
                        @if(isset($choice['active']) && !$choice['active']) :disabled="!selected.includes({{ \Illuminate\Support\Js::from((string) $choice['id']) }})" @endif
                        @if($name) name="{{ $name }}[]" @endif
                        @checked(in_array((string) $choice['id'], $selected, true))>
                    <span>{{ $choice['name'] }}@if(isset($choice['active']) && !$choice['active']) — Unavailable; remove this choice or select an active category.@endif</span>
                </label>
                @else
                    <button type="button" class="multi-select-option dropdown-single-option" role="option" data-dropdown-choice x-show="matches({{ \Illuminate\Support\Js::from($choice['name']) }})"
                        :aria-selected="String(selected) === {{ \Illuminate\Support\Js::from((string) $choice['id']) }}"
                        @click="selected = {{ \Illuminate\Support\Js::from($numericValues ? (int) $choice['id'] : (string) $choice['id']) }}; $el.closest('details').open = false; $refs.trigger.focus(); @if($alpineModel) $dispatch('dropdown-change', { id: {{ \Illuminate\Support\Js::from($id) }}, value: selected }); @endif">
                        {{ $choice['name'] }}
                    </button>
                @endif
            @empty
                <p class="multi-select-empty">{{ $emptyMessage }}</p>
            @endforelse
        </div>
    </details>
    @if($error)<p id="{{ $id }}-error" class="field-error">{{ $error }}</p>@endif
</div>
