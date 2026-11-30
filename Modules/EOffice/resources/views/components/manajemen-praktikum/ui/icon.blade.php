@props(['name', 'size' => 16])
@php
    $path = match ($name) {
        'plus' => 'M12 5v14 M5 12h14',
        'bell' => 'M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9 M10 21a2 2 0 0 0 4 0',
        'search' => 'M21 21l-4.35-4.35 M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0',
        'alert-circle' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20 M12 8v4 M12 16h.01',
        'lock' => 'M6 11V7a6 6 0 0 1 12 0v4 M5 11h14v10H5z M12 15v2',
        'info' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20 M12 11v6 M12 7h.01',
        'announcement' => 'M3 10v4h4l12 5V5L7 10H3z M7 14l2 7h3l-2-6 M22 9v6',
        'calendar' => 'M4 5h16v16H4z M8 3v4 M16 3v4 M4 11h16 M8 15h2 M14 15h2',
        'file' => 'M14 2H5v20h14V7z M14 2v5h5 M8 12h8 M8 16h6',
        'message' => 'M21 11a8 8 0 0 1-8 8H7l-4 3V5a2 2 0 0 1 2-2h8a8 8 0 0 1 8 8z M7 8h9 M7 12h6',
        'book' => 'M4 19.5A2.5 2.5 0 0 1 6.5 17H20 M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z',
        'users' => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M16 3a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-3-3.87 M13 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0',
        'person' => 'M20 21v-2a7 7 0 0 0-14 0v2 M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0',
        'clock' => 'M12 22a10 10 0 1 0 0-20 10 10 0 0 0 0 20 M12 6v6l4 2',
        'pin' => 'M16 3l5 5-4 1-4 4v4l-6-6h4l4-4 1-4 M2 22l6-6',
        'history' => 'M3 11a9 9 0 1 1 2.7 7 M3 4v7h7 M12 7v5l3 2',
        'check' => 'm5 12 4 4L19 6',
        'close' => 'm6 6 12 12 M6 18 18 6',
        'trash' => 'M3 6h18 M8 6V4h8v2 M19 6l-1 14H6L5 6 M10 11v5 M14 11v5',
        'arrow-left' => 'M19 12H5 m7-7-7 7 7 7',
        'arrow-right' => 'M5 12h14 m-7-7 7 7-7 7',
        'chevron-left' => 'm15 18-6-6 6-6',
        'chevron-down' => 'm6 9 6 6 6-6',
        'chevron-right' => 'm9 18 6-6-6-6',
        'upload' => 'M12 16V3 m-5 5 5-5 5 5 M4 15v6h16v-6',
        'file-check' => 'M14 2H5v20h14V7z M14 2v5h5 m-11 7 3 3 5-6',
        'key' => 'M15 13a5 5 0 1 0 0-10 5 5 0 0 0 0 10 M11.5 11.5 3 20v1h4v-4h4v-3 M16 7h.01',
        default => '',
    };
@endphp
<svg {{ $attributes->class(['mp-icon']) }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="{{ $path }}"/></svg>
