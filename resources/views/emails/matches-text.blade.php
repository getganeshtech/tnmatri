{{ $brand }}

{{ $heading }}
{{ $body }}

@foreach($matches as $match)
{{ $match['profile_code'] }} | {{ $match['name'] ?: 'Member profile' }}
Age: {{ $match['age'] ?? 'Not provided' }}
City: {{ $match['city'] ?: 'Not provided' }}
Education: {{ $match['education'] ?: 'Not provided' }}
Marriage status: {{ $match['marriage_status'] ?: 'Not provided' }}
View profile and photos: {{ $profileUrl.$match['id'] }}

@endforeach
{{ $button }}: {{ $url }}
