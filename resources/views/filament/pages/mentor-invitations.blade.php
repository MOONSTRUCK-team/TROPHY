<x-filament-panels::page>
    <div class="mentor-admin-content">
    @include('filament.pages.components.mentor-workspace-tabs', ['active' => 'invitations'])
    <p>Invite a mentor using a fixed email. Invitations are single use and expire 14 days after issue. An invitation does not create an account, verify email or record public-display consent.</p>
    @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
    <x-form-feedback :field-ids="['fullName' => 'invitation-full-name', 'email' => 'invitation-email', 'internalNote' => 'invitation-note']" />
    <form wire:submit="issue" class="account-form mentor-invitation-form"><p class="required-note">* Required field</p>
        <div>
            <label for="invitation-full-name">Full name <x-required-mark /></label>
            <input id="invitation-full-name" type="text" wire:model="fullName" maxlength="255" autocomplete="name" required aria-describedby="invitation-full-name-error" @error('fullName') aria-invalid="true" @enderror>
            @error('fullName')<p id="invitation-full-name-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="invitation-email">Fixed email <x-required-mark /></label>
            <input id="invitation-email" type="email" wire:model="email" maxlength="255" autocomplete="email" required aria-describedby="invitation-email-help invitation-email-error" @error('email') aria-invalid="true" @enderror>
            @error('email')<p id="invitation-email-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <p id="invitation-email-help" class="mentor-invitation-form-help">The invitation is bound to this email. An existing active mentor signs in with that account; another account role cannot be converted.</p>
        <div class="mentor-invitation-note-field">
            <label for="invitation-note">Internal note (optional, administrators only)</label>
            <textarea id="invitation-note" wire:model="internalNote" maxlength="1000" aria-describedby="invitation-note-error" @error('internalNote') aria-invalid="true" @enderror></textarea>
            @error('internalNote')<p id="invitation-note-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="issue">Send invitation</x-filament::button>
        <p wire:loading wire:target="issue" role="status">Saving invitation…</p>
    </form>
    <section aria-labelledby="invitations-heading" class="mentor-invitation-section">
        <h2 id="invitations-heading">Invitations</h2>
        <p>Email submission does not confirm delivery or acceptance. Resending or regenerating replaces every previous link with a new 14-day link; cancellation prevents unused-link redemption. A failed email leaves the invitation intact.</p>
        @if($invitations->isEmpty())
            <p>No invitations yet.</p><p>Send an invitation to invite a mentor.</p>
        @else
            <ul class="mentor-invitation-list">
                @foreach($invitations as $entry)
                    @php($invitation = $entry['record'])
                    <li id="invitation-{{ $invitation->id }}" wire:key="invitation-{{ $invitation->id }}">
                        <div class="mentor-workspace-card-header">
                            <div>
                                <h3>{{ $invitation->full_name }} <span class="mentor-invitation-record">#{{ $invitation->id }}</span></h3>
                                <p>{{ $invitation->email }}</p>
                            </div>
                        </div>
                        <dl class="mentor-workspace-statuses mentor-invitation-statuses">
                            <div><dt>Lifecycle</dt><dd><span class="mentor-status-badge">{{ $entry['lifecycle'] }}</span></dd></div>
                            <div><dt>Email transport</dt><dd><span class="mentor-status-badge">{{ $entry['transport'] }}</span></dd></div>
                            <div><dt>Expires</dt><dd><time datetime="{{ $invitation->expires_at->toIso8601String() }}">{{ $invitation->expires_at->toDateTimeString() }} {{ $invitation->expires_at->timezoneName }}</time></dd></div>
                        </dl>
                        @if($invitation->internal_notes)
                            <details class="mentor-invitation-note"><summary>Internal note (administrators only)</summary><p>{{ $invitation->internal_notes }}</p></details>
                        @endif
                        @if(!$invitation->accepted_at && !$invitation->cancelled_at && !$invitation->activated_at)
                            <div class="mentor-invitation-actions">
                            <x-filament::button type="button" color="gray" wire:click="resend({{ $invitation->id }}, {{ $invitation->generation }}, true)" wire:confirm="Resend invitation to {{ $invitation->email }}? Every previous link stops working; the new link is valid for 14 days." wire:loading.attr="disabled">Resend invitation</x-filament::button>
                            <x-filament::button type="button" color="gray" wire:click="regenerate({{ $invitation->id }}, {{ $invitation->generation }}, true)" wire:confirm="Regenerate and email a new invitation to {{ $invitation->email }}? Every previous link stops working; the new link is valid for 14 days." wire:loading.attr="disabled">Regenerate invitation link</x-filament::button>
                            <x-filament::button type="button" color="gray" wire:click="cancel({{ $invitation->id }}, {{ $invitation->generation }}, true)" wire:confirm="Cancel invitation to {{ $invitation->email }}? Its unused links will stop working." wire:loading.attr="disabled">Cancel invitation</x-filament::button>
                            </div>
                            <p wire:loading wire:target="resend,regenerate,cancel" role="status">Updating invitation…</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    </div>
</x-filament-panels::page>
