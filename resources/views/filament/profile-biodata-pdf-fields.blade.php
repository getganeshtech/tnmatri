<table class="fields">
    @foreach($fields as $label => $value)
        <tr><th scope="row">{{ $label }}</th><td class="separator">:</td><td class="field-value">{{ is_array($value) ? implode(', ', $value) : $value }}</td></tr>
    @endforeach
</table>
