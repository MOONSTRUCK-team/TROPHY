<x-filament-panels::page>
    <div class="mentor-admin-content">
    @include('filament.pages.components.mentor-workspace-tabs', ['active' => 'invitations'])
    <p>Invite a mentor using a fixed email. Invitations are single use and expire 14 days after issue. An invitation does not create an account, verify email or record public-display consent.</p>
    @if($statusMessage)<p role="status">{{ $statusMessage }}</p>@endif
    <x-form-feedback :field-ids="['fullName' => 'invitation-full-name', 'email' => 'invitation-email', 'internalNote' => 'invitation-note']" />
    <form wire:submit="issue" class="account-form">
        <div>
            <label for="invitation-full-name">Full name</label>
            <input id="invitation-full-name" type="text" wire:model="fullName" maxlength="255" autocomplete="name" required aria-describedby="invitation-full-name-error" @error('fullName') aria-invalid="true" @enderror>
            @error('fullName')<p id="invitation-full-name-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="invitation-email">Fixed email</label>
            <input id="invitation-email" type="email" wire:model="email" maxlength="255" autocomplete="email" required aria-describedby="invitation-email-help invitation-email-error" @error('email') aria-invalid="true" @enderror>
            <p id="invitation-email-help">The invitation is bound to this email. An existing active mentor signs in with that account; another account role cannot be converted.</p>
            @error('email')<p id="invitation-email-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="invitation-note">Internal note (optional, administrators only)</label>
            <textarea id="invitation-note" wire:model="internalNote" maxlength="1000" aria-describedby="invitation-note-error" @error('internalNote') aria-invalid="true" @enderror></textarea>
            @error('internalNote')<p id="invitation-note-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="issue">Send invitation</x-filament::button>
        <p wire:loading wire:target="issue" role="status">Saving invitation…</p>
    </form>
    <section aria-labelledby="invitations-heading" class="assistance-output">
        <h2 id="invitations-heading">Invitations</h2>
        <p>Email submission does not confirm delivery or acceptance. A failed email leaves the invitation and saved progress intact. An open invitation must be explicitly resent or cancelled before another can be issued.</p>
        @if($invitations->isEmpty())
            <p>No invitations yet.</p><p>Send an invitation to invite a mentor.</p>
        @else
            <ul>
                @foreach($invitations as $entry)
                    @php($invitation = $entry['record'])
                    <li id="invitation-{{ $invitation->id }}" wire:key="invitation-{{ $invitation->id }}">
                        <dl>
                            <dt>Record</dt><dd>#{{ $invitation->id }}</dd>
                            <dt>Purpose</dt><dd>Mentor invitation</dd>
                            <dt>Full name</dt><dd>{{ $invitation->full_name }}</dd>
                            <dt>Fixed email</dt><dd>{{ $invitation->email }}</dd>
                            <dt>Lifecycle</dt><dd>{{ $entry['lifecycle'] }}</dd>
                            <dt>Expires</dt><dd><time datetime="{{ $invitation->expires_at->toIso8601String() }}">{{ $invitation->expires_at->toDateTimeString() }} {{ $invitation->expires_at->timezoneName }}</time></dd>
                            <dt>Email transport</dt><dd>{{ $entry['transport'] }}</dd>
                            @if($invitation->internal_notes)<dt>Internal note (administrators only)</dt><dd>{{ $invitation->internal_notes }}</dd>@endif
                        </dl>
                        @if(!$invitation->accepted_at && !$invitation->cancelled_at && !$invitation->activated_at)
                            <p>Resending or regenerating invalidates every previous link. The newest link is valid for 14 days. Cancellation prevents unused-link redemption and preserves any existing account.</p>
                            <div class="mentor-admin-actions">
                            <x-filament::button type="button" wire:click="resend({{ $invitation->id }}, {{ $invitation->generation }}, true)" wire:confirm="Resend invitation to {{ $invitation->email }}? Every previous link stops working; the new link is valid for 14 days." wire:loading.attr="disabled">Resend invitation</x-filament::button>
                            <x-filament::button type="button" wire:click="regenerate({{ $invitation->id }}, {{ $invitation->generation }}, true)" wire:confirm="Regenerate and email a new invitation to {{ $invitation->email }}? Every previous link stops working; the new link is valid for 14 days." wire:loading.attr="disabled">Regenerate invitation link</x-filament::button>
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
