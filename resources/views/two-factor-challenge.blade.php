{{-- The second login step: a code from an authenticator app or an email, or a recovery code. --}}
@extends('admin::layouts.guest')

@section('heading', __('admin::auth.two_factor_heading'))

@section('content')
    <x-admin::auth.card :action="route('admin.two-factor.verify')">
        <x-admin::auth.status />

        @if ($usesRecoveryCode)
            <p>{{ __('admin::auth.two_factor_recovery_notice') }}</p>

            <x-admin::auth.input name="recovery_code" :label="__('admin::auth.two_factor_recovery_code')" autocomplete="off" autofocus />
        @else
            <p>
                @if ($method === \WebtopUs\Admin\TwoFactor\TwoFactorMethod::Email)
                    {{ __('admin::auth.two_factor_email_notice', ['email' => $email]) }}
                @else
                    {{ __('admin::auth.two_factor_authenticator_notice') }}
                @endif
            </p>

            <x-admin::auth.input name="code" :label="__('admin::auth.two_factor_code')" autocomplete="one-time-code" inputmode="numeric" autofocus />
        @endif

        <x-admin::auth.button>{{ __('admin::auth.two_factor_verify') }}</x-admin::auth.button>
    </x-admin::auth.card>

    @if (! $usesRecoveryCode && $method === \WebtopUs\Admin\TwoFactor\TwoFactorMethod::Email)
        <form method="POST" action="{{ route('admin.two-factor.resend') }}" class="mt-4 text-center text-sm">
            @csrf
            <button type="submit" class="cursor-pointer text-accent hover:underline">{{ __('admin::auth.two_factor_resend') }}</button>
        </form>
    @endif

    <x-admin::auth.links class="flex flex-wrap justify-center gap-x-4 gap-y-1">
        @if ($usesRecoveryCode)
            <a href="{{ route('admin.two-factor.challenge') }}" class="text-accent hover:underline">{{ __('admin::auth.two_factor_use_code') }}</a>
        @else
            <a href="{{ route('admin.two-factor.challenge', ['recovery' => 1]) }}" class="text-accent hover:underline">{{ __('admin::auth.two_factor_use_recovery') }}</a>
        @endif
        <a href="{{ route('admin.login') }}" class="text-accent hover:underline">{{ __('admin::auth.back_to_login') }}</a>
    </x-admin::auth.links>
@endsection
