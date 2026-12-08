<main class="profile-inspection profile-print">
    <nav class="profile-print-toolbar" aria-label="Print controls">
        <a href="{{ \App\Filament\Resources\ProfileDirectoryResource::getUrl('view', ['record' => $this->getRecord()->profile_code]) }}">Back to profile</a>
        <x-filament::button tag="a" color="gray" icon="heroicon-o-arrow-down-tray"
            :href="route('filament.moderation.biodata.download', ['code' => $this->getRecord()->profile_code])">Download Biodata PDF</x-filament::button>
        <x-filament::button icon="heroicon-o-printer" x-data x-on:click="window.print()">Print A4</x-filament::button>
    </nav>

    @include('filament.profile-biodata-sheet')
</main>
