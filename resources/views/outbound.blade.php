<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#006049">
    <link rel="manifest" href="/outbound-pwa/manifest.webmanifest">
    <link rel="apple-touch-icon" href="/outbound-pwa/icon-180.png">
    <title>Outbound · Bandung</title>
    @vite('resources/js/outbound/index.js')
</head>
<body>
    <div id="app" data-user="{{ auth()->id() }}" data-page="{{ request()->route('page') }}"
        data-base="{{ url('/outbound') }}" data-workspace="{{ route('workspace') }}"
        data-sheets="{{ config('outbound.url') || config('outbound.key') ? '1' : '0' }}"></div>
</body>
</html>
