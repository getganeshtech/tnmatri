<div>
    <dt>No. of Days</dt>
    <dd>{{ $hours === null ? 'No expiry' : rtrim(rtrim(number_format($hours / 24, 2, '.', ''), '0'), '.') }}</dd>
</div>
