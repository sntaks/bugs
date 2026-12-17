<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['title' => 'Testers', 'alwaysDark' => true])
    </head>
    <body class="min-h-screen bg-night font-sans text-ivory antialiased">
        <div class="flex min-h-screen flex-col">
            <header class="flex items-center justify-end px-6 py-5 sm:px-8">
                @auth
                    <a href="{{ route('dashboard') }}" class="nt-btn nt-btn-ghost">{{ __('Open console') }}</a>
                @else
                    <a href="{{ route('login') }}" class="nt-btn nt-btn-ghost">{{ __('Log in') }}</a>
                @endauth
            </header>

            <main class="flex flex-1 flex-col items-center justify-center px-6 pb-20 text-center">
                <img src="{{ asset('images/kadi-logo.webp') }}" alt="{{ __('Kadi') }}" width="228" height="96" class="mb-8 h-20 w-auto">

                <h1 class="font-card text-3xl font-bold text-ivory sm:text-4xl">{{ __('Tester Programme') }}</h1>

                <p class="mt-4 max-w-md text-base leading-relaxed text-soft">
                    {{ __('Play our games. Report the bugs you find. Get rewarded.') }}
                </p>

                <div class="my-10 h-px w-16 bg-line-2"></div>

                @auth
                    <a href="{{ route('dashboard') }}" class="nt-btn nt-btn-gold nt-btn-lg">{{ __('Open console') }}</a>
                @else
                    <a href="{{ route('login') }}" class="nt-btn nt-btn-gold nt-btn-lg">{{ __('Log in') }}</a>
                    <p class="mt-4 max-w-xs text-sm text-ash">{{ __('Accounts are by invitation.') }}</p>
                @endauth
            </main>

            <footer class="px-6 py-6 text-center text-xs text-ash">&copy; {{ date('Y') }} {{ __('Kadi Kings') }}</footer>
        </div>
    </body>
</html>
