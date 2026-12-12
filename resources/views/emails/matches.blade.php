<!doctype html>
<html lang="en">
<body style="margin:0;padding:16px;background:#f8f1f4;color:#301f2d;font-family:Arial,sans-serif">
<div style="max-width:560px;margin:auto;border:1px solid #ead9e2;border-radius:14px;background:#fff">
    <div style="padding:23px;background:#552340;color:#fff;border-radius:13px 13px 0 0">
        <p style="margin:0 0 8px;color:#f5dce8;font-size:13px;font-weight:bold">{{ $brand }}</p>
        <h1 style="margin:0;font-size:25px">{{ $heading }}</h1>
    </div>
    <div style="padding:18px">
        <p style="margin:0 0 16px;line-height:1.5">{{ $body }}</p>
        @foreach($matches as $match)
            <div style="margin:0 0 12px;padding:14px;border:1px solid #eadbe3;border-radius:9px;background:#fdf8fa">
                <p style="margin:0 0 4px;color:#6a2a4b;font-size:12px;font-weight:bold">{{ $match['profile_code'] }}</p>
                <h2 style="margin:0 0 8px;font-size:17px">{{ $match['name'] ?: 'Member profile' }}</h2>
                <p style="margin:0 0 9px;line-height:1.5;font-size:14px">
                    <strong>Age</strong> {{ $match['age'] ?? 'Not provided' }}<br>
                    <strong>City</strong> {{ $match['city'] ?: 'Not provided' }}<br>
                    <strong>Education</strong> {{ $match['education'] ?: 'Not provided' }}<br>
                    <strong>Marriage status</strong> {{ $match['marriage_status'] ?: 'Not provided' }}
                </p>
                <a href="{{ $profileUrl.$match['id'] }}" style="color:#692344;font-size:14px;font-weight:bold">View profile and photos</a>
            </div>
        @endforeach
        <p style="margin:18px 0 0"><a href="{{ $url }}" style="display:inline-block;padding:11px 16px;border-radius:6px;background:#692344;color:#fff;text-decoration:none;font-weight:bold">{{ $button }}</a></p>
    </div>
</div>
</body>
</html>
