<p>Your opportunity “{{ $opportunityTitle }}” was {{ $outcome }}.</p>
@if($mentorMessage)<p>Administrator message: {{ $mentorMessage }}</p>@endif
<p><a href="{{ route('account.opportunities') }}">View your opportunities and review decisions</a></p>
