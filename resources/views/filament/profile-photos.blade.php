<div style="display:flex;flex-wrap:wrap;gap:1rem">
    @forelse ($photos as $photo)
        @php($bytes = \Illuminate\Support\Facades\Storage::disk('local')->get($photo->path))
        <figure>
            @if (is_string($bytes))
                <img alt="Profile photo {{ $loop->iteration }}" src="data:image/jpeg;base64,{{ base64_encode($bytes) }}"
                    style="max-width:100%;max-height:12rem;border-radius:.5rem">
            @else
                <p>Preview unavailable</p>
            @endif
            <figcaption>
                {{ $photo->status === 'pending' ? 'Awaiting photo review' : ucfirst($photo->status) }}
                · {{ $photo->visibility === 'members' ? 'Visible to members after approval' : 'Only visible to member' }}
            </figcaption>
        </figure>
    @empty
        <p>{{ $emptyMessage }}</p>
    @endforelse
</div>
