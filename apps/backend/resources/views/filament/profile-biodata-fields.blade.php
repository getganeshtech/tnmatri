@if ($fields)
    <dl class="profile-biodata-fields">
        @foreach ($fields as $label => $value)
            <div>
                <dt>{{ $label }}</dt>
                <dd>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
@else
    <p class="profile-biodata-empty">No details provided.</p>
@endif
