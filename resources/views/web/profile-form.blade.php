<form class="form-stack" method="post" action="{{ route('web.action', ['action' => 'profile-step']) }}">
    @csrf
    <input type="hidden" name="step" value="{{ $step }}">
    @foreach($formFields as $field)
        @php
            $fieldValue = old($field['name'], $answer[$field['name']] ?? '');
        @endphp
        @if($field['type'] === 'textarea')
            <label>{{ $field['label'] }}<textarea id="field-{{ $field['name'] }}" name="{{ $field['name'] }}" rows="3" maxlength="500">{{ $fieldValue }}</textarea></label>
            @if($field['name'] === 'residential_address')
                <label class="check same-address"><input type="checkbox" data-copy-address="#field-residential_address" data-source-address="#field-permanent_address"> Same as permanent address</label>
            @endif
        @elseif($field['type'] === 'select')
            <label>{{ $field['label'] }}<select name="{{ $field['name'] }}" @if($field['required'] ?? false) required @endif><option value="">Choose one</option>@foreach($field['options'] as $value => $label)<option value="{{ $value }}" @selected((string) $fieldValue === (string) $value)>{{ $label }}</option>@endforeach</select></label>
        @elseif($field['type'] === 'multi')
            @php
                $selectedValues = is_array($fieldValue) ? $fieldValue : [];
            @endphp
            <fieldset class="checkbox-group"><legend>{{ $field['label'] }}</legend><div class="checkbox-options">@foreach($field['options'] as $value => $label)<label class="check"><input type="checkbox" name="{{ $field['name'] }}[]" value="{{ $value }}" @checked(in_array($value, $selectedValues, true))> {{ $label }}</label>@endforeach</div></fieldset>
        @elseif($field['type'] === 'checkbox')
            <label class="check"><input type="checkbox" name="{{ $field['name'] }}" value="1" required @checked($fieldValue)> {{ $field['label'] }}</label>
        @else
            <label>{{ $field['label'] }}<input type="{{ $field['type'] }}" name="{{ $field['name'] }}" value="{{ $fieldValue }}" @if($field['required'] ?? false) required @endif @if(isset($field['min'])) min="{{ $field['min'] }}" @endif @if(isset($field['max'])) max="{{ $field['max'] }}" @endif></label>
        @endif
    @endforeach
    <div class="profile-form-actions">
        @if($editing ?? false)
            <a class="button button-outline" href="/profile">Back</a>
        @elseif($step > 1)
            <a class="button button-outline" href="/profile?step={{ $step - 1 }}">Back</a>
        @else
            <a class="button button-outline" href="/dashboard">Back</a>
        @endif
        <button class="button" type="submit">{{ ($editing ?? false) ? 'Save changes for review' : ($step === 8 ? 'Submit profile for review' : 'Save and continue') }}</button>
    </div>
</form>
