<x-layout :title="$mentor['full_name'].' — TROPHY'">
    <article class="mentor-profile">
        <a class="text-link" href="{{ route('mentors.index') }}">Back to mentors</a>
        <p class="eyebrow">Meet your mentor</p>
        <h1>{{ $mentor['full_name'] }}</h1>
        <p>{{ $mentor['job_title'] }} · {{ $mentor['organization'] }}</p>
        <p class="availability">{{ \App\Enums\MentorAvailability::from($mentor['availability'])->label() }}</p>
        <section><h2>About</h2><p class="mentor-biography">{{ $mentor['biography'] }}</p></section>
        @foreach(['expertise_areas' => 'Expertise', 'industry_domains' => 'Industry / domain', 'support_types' => 'Support offered'] as $field => $label)
            <section><h2>{{ $label }}</h2><ul>@foreach($mentor[$field] as $choice)<li>{{ $choice['name'] }}</li>@endforeach</ul></section>
        @endforeach
        @if($mentor['availability'] !== 'not_accepting_requests')
            <section id="request-setup">
                <h2>Request mentorship</h2>
                <p>Students and startup representatives can request mentorship after confirming their email and completing their profile.</p>
                @guest
                    <a class="button" href="{{ route('login', ['mentor' => $mentor['id']]) }}">Log in to request mentorship</a>
                    <a class="text-link" href="{{ route('register', ['mentor' => $mentor['id']]) }}">Create a student or startup account</a>
                @else
                    @if(auth()->user()->isRequester())
                        @php($currentRequester = auth()->user()->fresh())
                        @if($currentRequester->credential_version !== (int) session('credential_version'))
                            <p>Your session has changed. Log in again before sending a request.</p>
                            <a class="button" href="{{ route('account') }}">Log in again</a>
                        @else
                        @if(isset($submittedRequestId) || app(\App\Services\Profiles\RequestEligibility::class)->allows(auth()->user()->fresh()))
                            <div x-data="{}" @if(isset($submittedRequestId) || $errors->any()) x-init="$nextTick(() => $refs.requestDialog.showModal())" @endif>
                                <button type="button" class="button" x-ref="requestTrigger" x-on:click="$refs.requestDialog.showModal()">Request mentorship</button>
                                <dialog id="mentorship-request-dialog" x-ref="requestDialog" aria-labelledby="mentorship-request-title" x-on:close="$refs.requestTrigger.focus()" class="request-dialog">
                                    <h2 id="mentorship-request-title">Request mentorship from {{ $mentor['full_name'] }}</h2>
                                    @if(isset($submittedRequestId))
                                        <p role="status">Request sent. The mentor will be notified. View My requests for the saved status.</p>
                                        <a class="button" href="{{ route('mentorship-requests.index') }}">My requests</a>
                                    @else
                                        <x-form-feedback :field-ids="['support_type_id' => 'request-support', 'message' => 'request-message']" />
                                        <form method="post" action="{{ route('mentorship-requests.store', ['mentor' => $mentor['id']]) }}" class="account-form" x-on:submit="$refs.sendButton.disabled = true">
                                            @csrf
                                            <label for="request-support">Support type</label>
                                            <select id="request-support" name="support_type_id" required autofocus @error('support_type_id') aria-invalid="true" aria-describedby="request-support-error" @enderror>
                                                <option value="">Choose support</option>
                                                @foreach($mentor['support_types'] as $support)<option value="{{ $support['id'] }}" @selected((string) old('support_type_id') === (string) $support['id'])>{{ $support['name'] }}</option>@endforeach
                                            </select>
                                            @error('support_type_id')<p id="request-support-error" class="field-error">{{ $message }}</p>@enderror
                                            <label for="request-message">Message to mentor</label>
                                            <textarea id="request-message" name="message" required maxlength="2000" aria-describedby="request-message-help{{ $errors->has('message') ? ' request-message-error' : '' }}" @error('message') aria-invalid="true" @enderror>{{ old('message') }}</textarea>
                                            <p id="request-message-help">Briefly describe what you would like help with. Up to 2,000 characters.</p>
                                            @error('message')<p id="request-message-error" class="field-error">{{ $message }}</p>@enderror
                                            <button type="submit" class="button" x-ref="sendButton">Send request</button>
                                        </form>
                                    @endif
                                    <button type="button" class="button button-secondary" x-on:click="$refs.requestDialog.close()">Close</button>
                                </dialog>
                            </div>
                        @else
                        <a class="button" href="{{ route('mentors.show', ['mentor' => $mentor['id'], 'request' => 1]) }}">Continue to request mentorship</a>
                        @endif
                        @endif
                    @else
                        <p>Mentorship requests are available to student and startup representative accounts.</p>
                    @endif
                @endguest
            </section>
        @endif
    </article>
</x-layout>
