    @php($detailLength = array_sum(array_map('mb_strlen', [...array_values($personal), ...array_values($family), ...array_values($contact)])))
    <article @class(['profile-print-sheet', 'profile-print-sheet--dense' => $detailLength > 900])>
        @foreach (['top-left', 'top-right', 'bottom-left', 'bottom-right'] as $corner)
            <svg class="profile-print-corner profile-print-corner--{{ $corner }}" viewBox="0 0 100 100" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.2">
                <path d="M0.8 100V23h12V13H0.8V0.8H13v12h10V0.8H100M3.8 100V26h12V10H3.8V3.8H10v12h16V3.8H100M29 7v12H19v10H7v71M7 19v-3m12-9h-3" />
            </svg>
        @endforeach
        <div class="profile-print-emblem">
            @include('filament.profile-ganesha')
        </div>
        <h1 class="fi-sr-only">Biodata for {{ $name }}</h1>

        <section class="profile-biodata-section" aria-labelledby="biodata-personal">
            <h2 id="biodata-personal">Personal Details</h2>
            <div class="profile-biodata-personal">
                @include('filament.profile-biodata-fields', ['fields' => $personal])
                <figure class="profile-print-portrait">
                    @if ($portrait)
                        <img src="data:image/jpeg;base64,{{ $portrait }}" alt="Profile portrait">
                    @else
                        <span>No approved photo</span>
                    @endif
                </figure>
            </div>
        </section>

        <section class="profile-biodata-section" aria-labelledby="biodata-family">
            <h2 id="biodata-family">Family Details</h2>
            @include('filament.profile-biodata-fields', ['fields' => $family])
        </section>

        <section class="profile-biodata-section" aria-labelledby="biodata-contact">
            <h2 id="biodata-contact">Contact Details</h2>
            @include('filament.profile-biodata-fields', ['fields' => $contact])
        </section>
        <p class="profile-print-brand">{{ $copyLabel }}</p>
    </article>
