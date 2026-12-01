<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <title inertia>{{ config('app.name', 'DukkanOS') }}</title>
        @vite('resources/js/app.ts')
        <x-inertia::head />
    </head>
    <body>
        <x-inertia::app />
    </body>
</html>
