<x-filament-panels::page>
    <x-filament::section>
        <p>Profile {{ $profile->profile_code }} · {{ $profile->display_name }}</p>
        <p>Traditional horoscope checks for participating members. Preference fit is shown separately.</p>
        @if ($ai_summary ?? null)
            <p>{{ $ai_summary }}</p>
        @endif
        @if (! $ready)
            <p>The profile needs approval, member discovery, and an enabled birth star and pada.</p>
        @elseif (! $recommendations)
            <p>No eligible profiles have opted into Porutham matching yet.</p>
        @endif
    </x-filament::section>
    @foreach ($recommendations as $entry)
        <x-filament::section :heading="$entry['profile']['name'].' · '.$entry['profile']['profile_code']" compact>
            <p><strong>{{ $entry['porutham']['matched'] }}/10 checks match</strong> · {{ $entry['porutham']['partial'] }} partial</p>
            @if ($entry['match']['score'] !== null)
                <p>{{ $entry['match']['score'] }}% preference fit</p>
            @endif
            <details>
                <summary>See all ten checks</summary>
                <ul>
                    @foreach ($entry['porutham']['checks'] as $check => $status)
                        <li>{{ $check }} · {{ match ($status) { 'match' => 'Match', 'partial' => 'Partial', default => 'No match' } }}</li>
                    @endforeach
                </ul>
            </details>
            <x-filament::link :href="\App\Filament\Resources\ProfileDirectoryResource::getUrl('view', ['record' => $entry['profile']['profile_code']])">View profile</x-filament::link>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
