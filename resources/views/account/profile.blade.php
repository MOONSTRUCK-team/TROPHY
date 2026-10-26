<x-layout title="Your profile — TROPHY"><section class="account-panel"><p class="eyebrow">YOUR ACCOUNT</p><h1>{{ $startup ? 'Startup representative profile' : 'Student profile' }}</h1><p><a class="text-link" href="{{ route('mentorship-requests.index') }}">My requests</a> · <a class="text-link" href="{{ route('mentors.index') }}">Find a mentor</a></p><x-form-feedback />
<div class="completion-notice" role="status"><strong>Your profile is {{ $missing ? 'incomplete' : 'complete' }}.</strong>
@if($missing)
<p>Add the following before requesting mentorship:</p><ul>@foreach($missing as $key)<li><a href="#{{ $key }}">{{ $fields[$key][0] }}</a></li>@endforeach</ul>
@else
<p>Your profile has the information needed for mentorship requests.</p>
@endif
</div><p>Your contact email and phone stay private. After a request is accepted, they are shared with that mentor while both accounts are active.</p>
<form method="POST" action="{{ route('account.profile.save') }}" class="account-form">@csrf @method('PUT')
@foreach($fields as $key=>[$label,$max])
@if(!in_array($key, ['industry_domain_id', 'development_stage']))<label for="{{ $key }}">{{ $label }} @if(in_array($key,$missing))<span>— Missing</span>@endif</label>@endif
@if($key==='industry_domain_id')
@if($unavailableDomain)<p class="multi-select-hint">Saved industry / domain: {{ $unavailableDomain->name }} — Unavailable. Choose an active domain before saving your profile.</p>@endif
<x-dropdown :id="$key" :name="$key" :label="$label.(in_array($key, $missing) ? ' — Missing' : '')" :options="collect(['' => 'Choose a domain'])->map(fn ($text, $value) => ['id' => $value, 'name' => $text])->values()->concat($domains->map(fn ($domain) => ['id' => $domain->id, 'name' => $domain->name]))->all()" :selected="old($key, $profile->$key)" :error="$errors->first($key)" />
@if($domains->isEmpty())<p class="field-error">Industry categories are being prepared. You can save your progress now.</p>@endif
@elseif($key==='development_stage')
<x-dropdown :id="$key" :name="$key" :label="$label.(in_array($key, $missing) ? ' — Missing' : '')" :options="collect(['' => 'Choose a stage', 'idea' => 'Idea', 'prototype' => 'Prototype', 'early_market' => 'Early market', 'growth' => 'Growth'])->map(fn ($text, $value) => ['id' => $value, 'name' => $text])->values()->all()" :selected="old($key, $profile->$key)" :error="$errors->first($key)" />
@elseif(in_array($key,['biography','description','goals','support_needed']))
<textarea id="{{ $key }}" name="{{ $key }}" maxlength="{{ $max }}" @if($errors->has($key)) aria-invalid="true" aria-describedby="{{ $key }}-error" @endif>{{ old($key,$profile->$key) }}</textarea>
@else
<input id="{{ $key }}" name="{{ $key }}" type="{{ match($key) {'contact_email'=>'email','contact_phone'=>'tel','website'=>'url','year_founded','team_size'=>'number',default=>'text'} }}" value="{{ old($key,$profile->$key) }}" @if($max) maxlength="{{ $max }}" @endif @if($key==='contact_email') required @endif @if($key==='team_size') min="1" @endif @if($key==='year_founded') min="1900" max="{{ now()->year }}" @endif @if($errors->has($key)) aria-invalid="true" aria-describedby="{{ $key }}-error" @endif>
@endif
@if(!in_array($key, ['industry_domain_id', 'development_stage']))@error($key)<p id="{{ $key }}-error" class="field-error">{{ $message }}</p>@enderror@endif
@endforeach
<button class="button" type="submit">Save profile</button></form>@if(!auth()->user()->hasVerifiedEmail())<p role="status"><a href="{{ route('verification.notice') }}">Confirm your email</a> before sending mentorship requests or submitting a mentor profile for review. You can save your progress now.</p>@else<p role="status">Your email is confirmed.</p>@endif</section></x-layout>
