<!doctype html>
<html lang="{{ app()->getLocale() === 'sr' ? 'sr-Latn' : app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('fonts/inter/index.css') }}">
    <title inertia>Paušalci</title>
    @vite('resources/js/workspace.js')
    @inertiaHead
</head>
<body>
    @inertia
</body>
</html>
