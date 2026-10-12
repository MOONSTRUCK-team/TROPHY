@if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
@if($errors->any())<div class="form-errors" role="alert" tabindex="-1"><strong>Please check the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
