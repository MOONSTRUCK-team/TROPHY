@props(['id', 'label', 'name' => null, 'value' => '', 'wireModel' => null, 'wireLive' => false, 'required' => false, 'error' => null])
@php
    $value = (string) ($value ?? '');
    $parts = explode('-', $value);
    $value = preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && checkdate((int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0), (int) ($parts[0] ?? 0)) ? $value : '';
@endphp
<div class="date-picker" x-data="{
    value: {{ $wireModel ? '$wire.entangle('.\Illuminate\Support\Js::from($wireModel).')'.($wireLive ? '.live' : '') : \Illuminate\Support\Js::from($value) }}, enhanced: false, open: false,
    year: 2000, month: 0, focused: '', today: '', panelLeft: 0,
    months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    init() {
        const now = new Date();
        this.today = this.iso(this.date(now.getFullYear(), now.getMonth(), now.getDate()));
        this.showMonth(this.value || this.today);
        this.enhanced = true;
        @if($wireModel) this.$watch('value', value => { if (value) this.showMonth(value); this.open = false; }); @endif
    },
    date(year, month, day) {
        const date = new Date(0);
        date.setUTCFullYear(year, month, day);
        return date;
    },
    iso(date) {
        return String(date.getUTCFullYear()).padStart(4, '0') + '-' + String(date.getUTCMonth() + 1).padStart(2, '0') + '-' + String(date.getUTCDate()).padStart(2, '0');
    },
    parts(value) { return value.split('-').map(Number); },
    displayDate(value) {
        if (!value) return 'DD.MM.YYYY.';
        const [year, month, day] = this.parts(value);
        return String(day).padStart(2, '0') + '.' + String(month).padStart(2, '0') + '.' + String(year).padStart(4, '0') + '.';
    },
    dayLabel(value) {
        const [year, month, day] = this.parts(value);
        return day + ' ' + this.months[month - 1] + ' ' + year;
    },
    showMonth(value) {
        const [year, month] = this.parts(value);
        this.year = year; this.month = month - 1; this.focused = value;
    },
    get cells() {
        const offset = (this.date(this.year, this.month, 1).getUTCDay() + 6) % 7;
        const days = this.date(this.year, this.month + 1, 0).getUTCDate();
        return Array.from({ length: Math.ceil((offset + days) / 7) * 7 }, (_, index) => {
            const day = index - offset + 1;
            return { key: index, day: day &gt; 0 &amp;&amp; day &lt;= days ? day : null, value: day &gt; 0 &amp;&amp; day &lt;= days ? this.iso(this.date(this.year, this.month, day)) : '' };
        });
    },
    focusDay() {
        this.$nextTick(() => this.$refs.calendar.querySelector('[data-date=\'' + this.focused + '\']')?.focus());
    },
    toggle() {
        if (this.open) { this.close(); return; }
        this.showMonth(this.value || this.today);
        this.open = true;
        this.$nextTick(() => {
            const rect = this.$el.getBoundingClientRect();
            this.panelLeft = Math.min(0, window.innerWidth - 8 - rect.left - this.$refs.calendar.offsetWidth);
            this.focusDay();
        });
    },
    close(restore = true) {
        this.$dispatch('dropdown-close', { id: {{ \Illuminate\Support\Js::from($id.'-month') }} });
        this.open = false;
        if (restore) this.$refs.trigger.focus();
    },
    select(value) { this.value = value; this.close(); },
    changeMonth(month, year = this.year) {
        year = Math.min(9999, Math.max(1, Number(year) || this.year));
        const date = this.date(year, Number(month), 1);
        if (date.getUTCFullYear() &lt; 1 || date.getUTCFullYear() &gt; 9999) return;
        this.year = date.getUTCFullYear(); this.month = date.getUTCMonth(); this.focused = this.iso(date);
    },
    moveDay(event) {
        const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
        if (!step) return;
        event.preventDefault();
        const [year, month, day] = this.parts(this.focused);
        const date = this.date(year, month - 1, day + step);
        if (date.getUTCFullYear() &lt; 1 || date.getUTCFullYear() &gt; 9999) return;
        this.showMonth(this.iso(date)); this.focusDay();
    }
}" @click.outside="close(false)" @keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); close(); }"
    @focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) close(false)"
    @dropdown-change="if ($event.detail.id === {{ \Illuminate\Support\Js::from($id.'-month') }}) changeMonth($event.detail.value)">
    <div :hidden="enhanced">
        <label for="{{ $id }}-native">{{ $label }} @if($required)<x-required-mark />@endif</label>
        <input id="{{ $id }}-native" type="date" @if($name) name="{{ $name }}" @endif value="{{ $value }}" :disabled="enhanced" @required($required)>
    </div>
    <input type="hidden" @if($name) name="{{ $name }}" @endif value="{{ $value }}" :value="value" disabled :disabled="!enhanced">
    <div hidden :hidden="!enhanced">
        <span id="{{ $id }}-label" class="date-picker-label">{{ $label }} @if($required)<x-required-mark />@endif</span>
        <button id="{{ $id }}" x-ref="trigger" type="button" class="date-picker-trigger"
            aria-labelledby="{{ $id }}-label {{ $id }}-value" aria-haspopup="dialog" aria-controls="{{ $id }}-calendar"
            @if($required) aria-required="true" @endif @if($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            :aria-expanded="open" @click="toggle()">
            <span id="{{ $id }}-value" x-text="displayDate(value)">{{ $value ? $parts[2].'.'.$parts[1].'.'.$parts[0].'.' : 'DD.MM.YYYY.' }}</span>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/></svg>
        </button>
        <div id="{{ $id }}-calendar" x-ref="calendar" class="date-picker-calendar" hidden :hidden="!open"
            :style="{ left: panelLeft + 'px' }" role="dialog" aria-modal="false" aria-labelledby="{{ $id }}-label {{ $id }}-month-heading">
            <div class="date-picker-navigation">
                <button type="button" aria-label="Previous month" :disabled="year === 1 &amp;&amp; month === 0" @click="changeMonth(month - 1)">‹</button>
                <span id="{{ $id }}-month-heading" aria-live="polite" x-text="months[month] + ' ' + year"></span>
                <button type="button" aria-label="Next month" :disabled="year === 9999 &amp;&amp; month === 11" @click="changeMonth(month + 1)">›</button>
            </div>
            <div class="date-picker-month-controls">
                <x-dropdown :id="$id.'-month'" label="Month" :searchable="false" alpine-model="month" :numeric-values="true" :hide-label="true" compact-class="date-picker-month"
                    :selected="0" :options="collect(['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'])->map(fn ($name, $index) => ['id' => $index, 'name' => $name])->all()" />
                <input type="number" aria-label="Year" min="1" max="9999" step="1" :value="year" @change="changeMonth(month, $event.target.value); $el.value = year" @keydown.enter.prevent="changeMonth(month, $event.target.value); $el.value = year; focusDay()" @keydown.tab="if (!$event.shiftKey) { $event.preventDefault(); changeMonth(month, $event.target.value); $el.value = year; focusDay(); }">
            </div>
            <div class="date-picker-weekdays" aria-hidden="true"><span>Mo</span><span>Tu</span><span>We</span><span>Th</span><span>Fr</span><span>Sa</span><span>Su</span></div>
            <div class="date-picker-days" role="group" :aria-label="months[month] + ' ' + year" @keydown="moveDay($event)">
                <template x-for="cell in cells" :key="cell.key">
                    <div class="date-picker-cell">
                        <button type="button" :hidden="!cell.day" :data-date="cell.value" :aria-label="cell.value ? dayLabel(cell.value) : ''"
                            :aria-pressed="value === cell.value" :aria-current="today === cell.value ? 'date' : null"
                            :tabindex="focused === cell.value ? 0 : -1" @focus="focused = cell.value" @click="select(cell.value)" x-text="cell.day"></button>
                    </div>
                </template>
            </div>
            <button type="button" class="date-picker-clear" @click="select('')">Clear date</button>
        </div>
    </div>
    @if($error)<p id="{{ $id }}-error" class="field-error">{{ $error }}</p>@endif
</div>
