<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Biodata for {{ $name }}</title>
    <style>
        {!! $styles !!}
        @media print { .profile-print-sheet { zoom: {{ $scale }}; } }
    </style>
</head>
<body>
    <main class="profile-inspection profile-print">
        @include('filament.profile-biodata-sheet')
    </main>
</body>
</html>
