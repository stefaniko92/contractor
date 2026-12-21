<!doctype html>
<html lang="sr-Latn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('fonts/filament/filament/inter/index.css') }}">
    <title inertia>Paušalci</title>
    @vite('resources/js/workspace.js')
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
