<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        {{-- Dark-mode flash prevention. Reads the same key as hooks/use-appearance.tsx.
             TODO Phase 14: add nonce attribute for CSP (requires nonce injection middleware). --}}
        <script>
            (function () {
                var a = localStorage.getItem('appearance');
                if (a === 'dark' || (a !== 'light' && window.matchMedia('(prefers-color-scheme:dark)').matches)) {
                    document.documentElement.classList.add('dark');
                }
            }());
        </script>

        <title inertia>{{ config('app.name', 'AMIS') }}</title>

        <link rel="icon" type="image/png" href="/favicon.png">

        @routes
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
