<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head', ['title' => 'Testers', 'alwaysDark' => true])
    </head>
    <body class="min-h-screen bg-night font-sans text-ivory antialiased">
        <header class="mx-auto flex max-w-6xl items-center justify-between px-6 py-5">
            <a href="{{ route('home') }}" class="flex items-center gap-3 rounded-control focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-gold">
                <img src="{{ asset('images/kadi-logo.webp') }}" alt="" width="70" height="40" class="h-10 w-auto">
                <span class="font-card text-lg font-bold tracking-wide text-ivory">{{ __('Kadi Kings Testers') }}</span>
            </a>

            <nav class="flex items-center gap-2">
                @auth
                    <a href="{{ route('dashboard') }}" class="nt-btn nt-btn-gold">{{ __('Open console') }}</a>
                @else
                    <a href="{{ route('login') }}" class="nt-btn nt-btn-ghost">{{ __('Log in') }}</a>
                @endauth
            </nav>
        </header>

        <main>
            <section class="mx-auto grid max-w-6xl items-center gap-12 px-6 pt-10 pb-20 lg:grid-cols-[1.1fr_1fr] lg:pt-16">
                <div class="order-2 lg:order-1">
                    <h1 class="font-card text-4xl leading-tight font-extrabold text-ivory sm:text-5xl">
                        {{ __('Test Kadi Kings games. Get paid for what you find.') }}
                    </h1>
                    <p class="mt-6 max-w-xl text-lg leading-relaxed text-soft">
                        {{ __('Testers play our games, report the bugs they run into, and earn a reward for every bug an admin accepts. Your earnings go to your wallet and out to M-Pesa.') }}
                    </p>

                    <div class="mt-10 flex flex-wrap items-center gap-4">
                        @auth
                            <a href="{{ route('dashboard') }}" class="nt-btn nt-btn-gold nt-btn-lg">{{ __('Open console') }}</a>
                        @else
                            <a href="{{ route('login') }}" class="nt-btn nt-btn-gold nt-btn-lg">{{ __('Log in') }}</a>
                            <p class="max-w-xs text-sm leading-snug text-ash">
                                {{ __('Accounts are by invitation. Your welcome email has a link to set your password.') }}
                            </p>
                        @endauth
                    </div>
                </div>

                <div class="order-1 flex justify-center lg:order-2">
                    <img src="{{ asset('images/kadi-logo.webp') }}" alt="{{ __('Kadi Kings') }}" width="480" height="275" class="w-full max-w-md drop-shadow-[0_18px_40px_rgb(0_0_0/0.55)]">
                </div>
            </section>

            <section class="border-y border-line bg-felt">
                <div class="mx-auto max-w-6xl px-6 py-16">
                    <h2 class="font-card text-2xl font-bold text-ivory">{{ __('How testing works') }}</h2>

                    <ol class="mt-10 grid gap-10 md:grid-cols-3">
                        @foreach ([
                            [__('Play'), __('Play Kadi and the other Kadi Kings games on your tester account, the way real players do.')],
                            [__('Report'), __('Hit something broken? Submit it with the steps to reproduce it and a screenshot or screen recording.')],
                            [__('Get paid'), __('When an admin accepts your bug, the reward lands in your wallet. Withdraw it to M-Pesa.')],
                        ] as $index => [$step, $text])
                            <li class="flex gap-4">
                                <span class="font-card flex size-10 shrink-0 items-center justify-center rounded-full border border-line-2 text-lg font-bold text-gold" aria-hidden="true">{{ $index + 1 }}</span>
                                <div>
                                    <h3 class="text-lg font-semibold text-ivory">{{ $step }}</h3>
                                    <p class="mt-2 leading-relaxed text-soft">{{ $text }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </section>

            @if ($categories->isNotEmpty())
                <section class="mx-auto max-w-6xl px-6 py-20">
                    <h2 class="font-card text-2xl font-bold text-ivory">{{ __('What a bug is worth') }}</h2>
                    <p class="mt-3 max-w-2xl leading-relaxed text-soft">
                        {{ __('The reward depends on the kind of bug and how serious it is. An admin sets the final amount within the range when accepting your report.') }}
                    </p>

                    <ul class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($categories as $category)
                            <li class="rounded-tile border border-gold-dim/50 bg-[#0b0a08] p-5 shadow-soft">
                                <p class="font-card text-2xl font-bold text-gold">
                                    {{ __('KES :min–:max', ['min' => number_format((float) $category->base_min_amount), 'max' => number_format((float) $category->base_max_amount)]) }}
                                </p>
                                <h3 class="mt-3 font-semibold text-ivory">{{ $category->name }}</h3>
                                @if ($category->description)
                                    <p class="mt-1 text-sm leading-relaxed text-ash">{{ $category->description }}</p>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </main>

        <footer class="border-t border-line">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-6 py-8 text-sm text-ash">
                <p>&copy; {{ date('Y') }} {{ __('Kadi Kings') }}</p>
                <p>{{ __('Questions about your account? Contact your programme admin.') }}</p>
            </div>
        </footer>
    </body>
</html>
