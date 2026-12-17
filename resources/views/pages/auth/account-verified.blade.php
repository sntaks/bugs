<x-layouts::auth :title="__('Email verified')">
    <div class="mt-4 flex flex-col gap-5 text-center">
        <h1 class="font-card text-2xl text-ivory">{{ __('Email verified') }}</h1>
        <p class="text-soft">
            {{ __('Thanks, :name. Your email is confirmed.', ['name' => $user->name]) }}
        </p>
        <p class="text-soft">
            {{ __('We have sent a welcome email to :email with a link to set your password. The link works for 60 minutes.', ['email' => $user->email]) }}
        </p>
        <a href="{{ route('login') }}" class="nt-btn nt-btn-ghost self-center">{{ __('Go to log in') }}</a>
    </div>
</x-layouts::auth>
