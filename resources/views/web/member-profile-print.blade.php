@php
    $translate = fn (string $text) => $translations[strtolower($text)] ?? $text;
    $name = $profile['name'] ?: $translate('Matrimony profile');
    $formatLabel = fn (string $label) => ucwords(str_replace('_', ' ', $label));
    $formatValue = fn ($value) => preg_replace_callback(
        '/(?<![\p{L}\p{N}])\p{Ll}/u',
        fn ($match) => mb_strtoupper($match[0]),
        str_replace('_', ' ', $value === 'nonvegetarian' ? 'non-vegetarian' : (string) $value),
    );
    $localizedValue = function (string $label, $value) use ($formatValue, $translate) {
        if (in_array($label, ['name', 'father_name', 'mother_name'], true)) {
            return $value;
        }

        if (in_array($label, ['background', 'lifestyle', 'interests'], true)) {
            return implode(', ', array_map($translate, array_map('trim', explode(',', $formatValue($value)))));
        }

        return $translate(in_array($label, ['education', 'occupation'], true) ? (string) $value : $formatValue($value));
    };
    $brand = config('matrimony.brand') === 'indianmatrimony' ? 'Indian Matrimony' : 'Tamizhan Matrimony';
@endphp
<!doctype html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $name }} | {{ $translate('A4 profile') }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        @unless($download)
        @font-face { font-family: "Profile Tamil"; src: url("{{ asset('fonts/noto-sans-tamil.woff2') }}") format("woff2"); font-weight: 100 900; unicode-range: U+0B80-0BFF; }
        @endunless
        * { box-sizing: border-box; }
        body { margin: 0; background: #f5eef2; color: #211a22; font: 10pt "Profile Tamil", "DejaVu Sans", sans-serif; }
        .sheet { max-width: 182mm; margin: 0 auto; padding: 5mm 0; }
        h1 { margin: 1mm 0 2mm; color: #552340; font-size: 21pt; line-height: 1.15; }
        h2 { margin: 3mm 0 1mm; color: #552340; font-size: 11pt; page-break-after: avoid; }
        p { margin: 0 0 1mm; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { text-align: left; vertical-align: top; overflow-wrap: break-word; }
        .heading { border-bottom: 2pt solid #6a3152; }
        .heading td { padding: 0 0 3mm; vertical-align: middle; }
        .heading .brand { color: #6a3152; font-weight: bold; }
        .heading .portrait { width: 31mm; padding-left: 3mm; text-align: right; }
        .portrait img { display: inline-block; max-width: 28mm; max-height: 34mm; }
        .fields th { width: 37%; color: #453643; }
        .fields th, .fields td { padding: .8mm 2mm; line-height: 1.25; border-bottom: 1px solid #eae0e7; }
        tr { page-break-inside: avoid; }
        .toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; max-width: 210mm; margin: 0 auto; padding: 1rem; }
        .toolbar a, .toolbar button { padding: .55rem .75rem; border: 1px solid #a1718f; border-radius: .4rem; background: #fff; color: #552340; font: inherit; text-decoration: none; cursor: pointer; }
        .toolbar button { background: #552340; color: #fff; }
        .toolbar p { width: 100%; color: #52444f; }
        .print-language { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; }
        .print-language [aria-current="true"] { background: #552340; color: #fff; }
        .photo-sheet { text-align: center; }
        .photo-sheet h2 { margin-top: 0; }
        .photo-sheet img { display: block; height: auto; max-width: 100%; max-height: 248mm; margin: 2mm auto 0; }
        @media screen {
            .sheet { width: calc(100% - 1.25rem); padding: clamp(.8rem, 4vw, 2rem); background: #fff; }
            .photo-sheet { margin-top: .8rem; }
        }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { max-width: none; width: 100%; margin: 0; padding: 0; }
            .photo-sheet { break-before: page; page-break-before: always; }
        }
    </style>
</head>
<body>
    @unless($download)
        <nav class="toolbar" aria-label="{{ $translate('Profile print options') }}">
            <a href="{{ url('/profiles/'.$profile['id']) }}">{{ $translate('Back to profile') }}</a>
            <button type="button" onclick="window.print()">{{ $translate('Print / Save as PDF') }}</button>
            @unless($browserOnly)
                <a href="{{ route('member.profile.print', ['item' => $profile['id'], 'lang' => $language, 'download' => 1]) }}">{{ $translate('Download PDF') }}</a>
            @endunless
            <div class="print-language" role="group" aria-label="{{ $translate('Print language') }}">
                <span>{{ $translate('Print language') }}</span>
                @foreach(['en' => 'English', 'ta' => 'தமிழ்'] as $option => $label)
                    <a lang="{{ $option }}" href="{{ route('member.profile.print', ['item' => $profile['id'], 'lang' => $option]) }}" @if($language === $option) aria-current="true" @endif>{{ $label }}</a>
                @endforeach
            </div>
            <p>{{ $translate('A4 portrait preview') }}@if($browserOnly). {{ $translate('Use Print / Save as PDF to preserve the profile text.') }}@endif</p>
        </nav>
    @endunless
    <main class="sheet">
        <table class="heading" role="presentation">
            <tr>
                <td>
                    <p class="brand">{{ $translate($brand) }}</p>
                    <h1>{{ $name }}</h1>
                    @if(!empty($profile['profile_code']))<p>{{ $translate('Profile ID') }} {{ $profile['profile_code'] }}</p>@endif
                    @if(isset($profile['age']))<p>{{ $profile['age'] }} {{ $language === 'ta' ? $translate('Years') : 'years' }}</p>@endif
                </td>
                @if($portrait)<td class="portrait"><img src="{{ $portrait }}" alt="{{ $translate('Profile photo') }}"></td>@endif
            </tr>
        </table>
        @foreach($profile['detail'] ?? [] as $section => $fields)
            @php
                $visible = array_filter($fields, fn ($value) => is_scalar($value) && filled($value));
            @endphp
            @if($visible)
                <section>
                    <h2>{{ $translate($formatLabel($section)) }}</h2>
                    <table class="fields">
                        @foreach($visible as $label => $value)
                            <tr><th scope="row">{{ $translate($formatLabel($label)) }}</th><td>{{ $localizedValue($label, $value) }}</td></tr>
                        @endforeach
                    </table>
                </section>
            @endif
        @endforeach
    </main>
    @if($photoPageWidth)
        <section class="sheet photo-sheet">
            <h2>{{ $translate('Profile photo') }}</h2>
            @if(!empty($profile['profile_code']))<p>{{ $profile['profile_code'] }}</p>@endif
            <img src="{{ $portrait }}" alt="{{ $translate('Profile photo') }}" style="width: {{ $photoPageWidth }}mm">
        </section>
    @endif
</body>
</html>
