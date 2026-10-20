@if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
@if($errors->any())
    <div class="form-errors" role="alert" tabindex="-1">
        <strong>Please check the following:</strong>
        <ul>
            @foreach($errors->getMessages() as $field => $messages)
                @foreach($messages as $error)
                    <li><a href="#{{ explode('.', $field)[0] }}">{{ $error }}</a></li>
                @endforeach
            @endforeach
        </ul>
    </div>
@endif
