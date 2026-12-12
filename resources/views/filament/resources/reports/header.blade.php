@assets
    <link rel="stylesheet" href="{{ asset('css/admin-safety-reports.css') }}">
@endassets

<header class="safety-reports-header">
    <div class="safety-reports-header-icon" aria-hidden="true">
        <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedShieldCheck" />
    </div>
    <div>
        <h1>{{ $this->getHeading() }}</h1>
        <p>Review member reports about impersonation, harassment, suspicious payment requests, or inappropriate content.</p>
    </div>
</header>
