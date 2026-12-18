<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ \Modules\Association\Models\ParametrePlateforme::valeur('app_nom', config('app.name', 'Tontine')) }}</title>

        @if (($appLogo = \Modules\Association\Models\ParametrePlateforme::valeur('app_logo')))
            <link rel="icon" href="{{ asset('storage/'.ltrim($appLogo, '/')) }}">
        @endif

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="bg-[#F5F5F0] antialiased">
        @inertia
    </body>
</html>
