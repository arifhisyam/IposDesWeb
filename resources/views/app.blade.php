<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title inertia>{{ config('app.name', 'iPos Web 4.0') }}</title>
        <link rel="icon" type="image/x-icon" href="/assets/icons/icon_001_this_Icon.ico" />
        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.jsx'])
        @inertiaHead
    </head>
    <body class="h-screen w-screen overflow-hidden bg-[#d6e4f0] text-[12px] text-[#1f2937] antialiased select-none">
        @inertia
    </body>
</html>
