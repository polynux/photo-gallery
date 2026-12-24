<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title }} | Pinaton Photographie</title>
    @if ($robots)
        <meta name="robots" content="{{ $robots }}">
    @endif
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon">

    {{-- Declared here, not in gallery.css: the Vite dev server cannot resolve files from public/. --}}
    <link rel="preload" href="{{ asset('fonts/hanken-grotesk/hanken-grotesk-latin.woff2') }}" as="font" type="font/woff2" crossorigin>
    <style>
        @font-face {
            font-family: 'Hanken Grotesk';
            font-weight: 100 900;
            font-display: swap;
            src: url('{{ asset('fonts/hanken-grotesk/hanken-grotesk-latin-ext.woff2') }}') format('woff2');
            unicode-range: U+0100-02BA, U+02BD-02C5, U+02C7-02CC, U+02CE-02D7, U+02DD-02FF, U+0304, U+0308, U+0329, U+1D00-1DBF, U+1E00-1E9F, U+1EF2-1EFF, U+2020, U+20A0-20AB, U+20AD-20C4, U+2113, U+2C60-2C7F, U+A720-A7FF;
        }
        @font-face {
            font-family: 'Hanken Grotesk';
            font-weight: 100 900;
            font-display: swap;
            src: url('{{ asset('fonts/hanken-grotesk/hanken-grotesk-latin.woff2') }}') format('woff2');
            unicode-range: U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD;
        }
    </style>

    @vite('resources/css/gallery.css')
    {{ $head ?? '' }}
</head>

<body>
    {{ $slot }}
</body>

</html>
