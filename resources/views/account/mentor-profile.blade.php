<x-layout title="Your mentor profile — TROPHY">
    <section class="account-panel">
        <p class="eyebrow">YOUR MENTOR ACCOUNT</p>
        <h1>Mentor profile</h1>
        <x-form-feedback />
        <div class="completion-notice" role="status">
            <strong>Your profile is {{ $missing ? 'incomplete' : 'complete' }}.</strong>
            <p>Your profile is private. Review status: {{ str_replace('_', ' ', $profile->approval_status->value) }}.</p>
            @if($missing)
                <p>Add the following to complete your profile:</p>
                <ul>@foreach($missing as $key)<li><a href="#{{ $key }}">{{ $fields[$key][0] }}</a></li>@endforeach</ul>
            @endif
        </div>
        <form method="POST" action="{{ route('account.mentor.save') }}" class="account-form">
            @csrf
            @method('PUT')
            @foreach(['Professional details' => ['full_name', 'organization', 'job_title', 'biography'], 'Expertise and support' => ['expertise_areas', 'industry_domains', 'support_types'], 'Private contact details' => ['contact_email', 'contact_phone', 'availability']] as $heading => $keys)
                <h2>{{ $heading }}</h2>
                @if($heading === 'Private contact details')
                    <p>Your contact email and phone stay private. After a mentorship request is accepted, they are shared with that participant while both accounts are active. Your login email stays unchanged.</p>
                @endif
                @foreach($keys as $key)
                    @php([$label, $max] = $fields[$key])
                    @if(in_array($key, ['expertise_areas', 'industry_domains', 'support_types']))
                        <div id="{{ $key }}" tabindex="-1"><strong>{{ $label }}</strong><p>Categories are being prepared. You can save your progress now.</p></div>
                    @else
                        <label for="{{ $key }}">{{ $label }} @if(in_array($key, $missing))<span>— Missing</span>@endif</label>
                        @if($key === 'availability')
                            <select id="{{ $key }}" name="{{ $key }}" @if($errors->has($key)) aria-invalid="true" aria-describedby="{{ $key }}-error" @endif>
                                @foreach($availabilityOptions as $option)<option value="{{ $option->value }}" @selected(old($key, $profile->availability->value) === $option->value)>{{ $option->label() }}</option>@endforeach
                            </select>
                        @elseif($key === 'biography')
                            <textarea id="{{ $key }}" name="{{ $key }}" maxlength="{{ $max }}" @if($errors->has($key)) aria-invalid="true" aria-describedby="{{ $key }}-error" @endif>{{ old($key, $profile->$key) }}</textarea>
                        @else
                            <input id="{{ $key }}" name="{{ $key }}" type="{{ match($key) { 'contact_email' => 'email', 'contact_phone' => 'tel', default => 'text' } }}" value="{{ old($key, $profile->$key) }}" maxlength="{{ $max }}" @if($key === 'contact_email') required @endif @if($errors->has($key)) aria-invalid="true" aria-describedby="{{ $key }}-error" @endif>
                        @endif
                        @error($key)<p id="{{ $key }}-error" class="field-error">{{ $message }}</p>@enderror
                    @endif
                @endforeach
            @endforeach
            <h2>Public-display consent</h2>
            <p>You have not given public-display consent. Saving this draft keeps it private.</p>
            <button class="button" type="submit">Save profile</button>
        </form>
        @if(!auth()->user()->hasVerifiedEmail())
            <p role="status"><a href="{{ route('verification.notice') }}">Confirm your email</a> before submitting a mentor profile for review. You can save your progress now.</p>
        @else
            <p role="status">Your email is confirmed.</p>
        @endif
    </section>
</x-layout>
