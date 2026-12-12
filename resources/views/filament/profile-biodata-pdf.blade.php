<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Biodata for {{ $name }}</title>
    <style>
        @page { margin: 12pt 29pt 27pt; }
        body { margin: 0; color: #261f24; font: 9pt DejaVu Sans, sans-serif; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { text-align: left; vertical-align: top; overflow-wrap: break-word; }
        .heading { border-bottom: 2pt solid #b48353; margin-bottom: 23pt; }
        .heading td { padding: 3pt 0 8pt; vertical-align: middle; }
        .heading h1 { margin: 0; color: #60223f; font-size: 23pt; }
        .copy-label { margin: 1pt 0 0 8pt; color: #60223f; font-weight: bold; font-size: 8pt; }
        .heading .contact-summary { width: 39%; font-size: 8pt; font-weight: bold; }
        .contact-summary p { margin: 0 0 2pt; }
        .profile-name { margin: 0 0 3pt; font-size: 15pt; }
        h2 { font-size: 11pt; color: #60223f; margin: 12pt 0 4pt; page-break-after: avoid; }
        .personal-heading { margin-top: 0; }
        .fields { table-layout: auto; }
        .fields th, .fields td { padding: 3.6pt 5pt; line-height: 1.22; }
        .fields th { width: 142pt; }
        .fields .separator { width: 8pt; padding-left: 0; padding-right: 0; }
        .fields .field-value { width: 100%; }
        .portrait { width: 38%; padding-left: 8pt; }
        .profile-id { display: block; text-align: center; font-size: 14pt; margin: -5pt 0 7pt; }
        .portrait img { display: block; width: auto; max-width: 100%; height: auto; max-height: 300pt; margin: 0 auto; }
        .supplement { page-break-before: always; padding-top: 21pt; }
        .biodata-chart { margin-top: 16pt; page-break-inside: avoid; }
        .biodata-chart h2 img { width: 94pt; height: auto; }
        .biodata-chart table { width: 350pt; }
        .biodata-chart td { border: 1pt solid #b48353; height: 40pt; padding: 4pt; text-align: center; vertical-align: middle; }
        .biodata-chart .saved-rasi { color: #60223f; font-weight: bold; }
    </style>
</head>
<body>
    <table class="heading"><tr>
        <td><h1>Profile Biodata</h1><p class="copy-label">{{ $copyLabel }}</p></td>
        <td class="contact-summary">
            @if(isset($contact['Residential address']))<p>Residential address<br>{{ $contact['Residential address'] }}</p>@endif
            @foreach(['Mobile number', 'Email address'] as $label)
                @if(isset($contact[$label]))<p>{{ $label }} &nbsp; {{ $contact[$label] }}</p>@endif
            @endforeach
        </td>
    </tr></table>
    <h3 class="profile-name">{{ $name }}</h3>
    @php
        $remainingPersonal = array_intersect_key($personal, array_flip(['Diet', 'Interests']));
    @endphp
    <table><tr>
        <td>
            <h2 class="personal-heading">Personal and Birth Details</h2>
            @include('filament.profile-biodata-pdf-fields', ['fields' => array_diff_key($personal, $remainingPersonal)])
        </td>
        <td class="portrait">
            @if(isset($personal['Profile ID']))<strong class="profile-id">{{ $personal['Profile ID'] }}</strong>@endif
            @if($portrait)<img src="data:image/jpeg;base64,{{ $portrait }}" alt="Profile portrait">@endif
        </td>
    </tr></table>
    @if($remainingPersonal)
        @include('filament.profile-biodata-pdf-fields', ['fields' => $remainingPersonal])
    @endif
    @foreach(['Family and Lifestyle' => $family, 'Contact Details' => $contact] as $heading => $fields)
        @if($fields)
            <h2>{{ $heading }}</h2>
            @include('filament.profile-biodata-pdf-fields', ['fields' => $fields])
        @endif
    @endforeach
    @if($account || $preferences)
        <div class="supplement">
            @foreach(['Account Verification Details' => $account, 'Partner Preferences Details' => $preferences] as $heading => $fields)
                @if($fields)
                    <h2>{{ $heading }}</h2>
                    @include('filament.profile-biodata-pdf-fields', ['fields' => $fields])
                @endif
            @endforeach
        </div>
    @endif
    @php
        $signs = \App\Modules\Matchmaking\BirthOptions::RASIS;
        $chartRows = [[$signs[11], $signs[0], $signs[1], $signs[2]], [$signs[10], null, $signs[3]], [$signs[9], $signs[4]], [$signs[8], $signs[7], $signs[6], $signs[5]]];
    @endphp
    <section class="biodata-chart">
        <h2><img src="data:image/png;base64,{{ base64_encode(file_get_contents(resource_path('biodata-chart-title.png'))) }}" alt="ஜாதக கட்டம்"></h2>
        <table aria-label="Rasi chart">
            @foreach($chartRows as $row)
                <tr>
                    @foreach($row as $sign)
                        @if($sign === null)
                            <td colspan="2" rowspan="2">Rasi Chart</td>
                        @else
                            <td class="{{ ($personal['Rasi'] ?? null) === $sign ? 'saved-rasi' : '' }}">
                                {{ $sign }}
                                @if(($personal['Rasi'] ?? null) === $sign)
                                    <br>Saved Rasi
                                @endif
                            </td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </table>
        <p>{{ isset($personal['Rasi']) ? 'Saved Rasi is marked. Planetary positions are not calculated.' : 'No Rasi has been saved for this profile.' }}</p>
    </section>
</body>
</html>
