<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['alwaysDark' => true])
    </head>
    <body class="min-h-screen bg-night font-sans text-ivory antialiased">
        <div class="flex min-h-screen flex-col items-center justify-center px-6 py-12">
            <a href="{{ route('home') }}" class="mb-8 flex flex-col items-center gap-3 rounded-control focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-gold" wire:navigate>
                <img src="{{ asset('images/kadi-logo.webp') }}" alt="" width="160" height="92" class="h-20 w-auto drop-shadow-[0_14px_34px_rgb(0_0_0/0.42)]">
                <span class="font-card text-lg font-bold tracking-wide text-ivory">{{ __('Kadi Kings Testers') }}</span>
            </a>

            <div class="nt-panel w-full max-w-sm p-8">
                {{ $slot }}
            </div>
        </div>

        @fluxScripts
    </body>
</html>
