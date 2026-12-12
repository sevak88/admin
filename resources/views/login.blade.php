{{-- The login page. --}}
@extends('admin::layouts.guest')

@section('heading', __('admin::auth.login_heading', ['app' => config('app.name')]))

@section('content')
    <x-admin::auth.card :action="route('admin.login.store')">
        <x-admin::auth.status />

        <x-admin::auth.input name="email" type="email" :label="__('admin::auth.email')" :value="old('email')" autocomplete="username" autofocus />

        <x-admin::auth.input name="password" type="password" :label="__('admin::auth.password')" autocomplete="current-password">
            @if (config('admin.password_reset.enabled'))
                <x-slot:aside>
                    <a href="{{ route('admin.password.request') }}" class="text-sm text-accent hover:underline">{{ __('admin::auth.forgot_password') }}</a>
                </x-slot:aside>
            @endif
        </x-admin::auth.input>

        <x-admin::auth.turnstile page="login" />

        <x-admin::auth.button>{{ __('admin::auth.log_in') }}</x-admin::auth.button>
    </x-admin::auth.card>

    @if (config('admin.registration.enabled'))
        <x-admin::auth.links>
            {{ __('admin::auth.new_here') }} <a href="{{ route('admin.register') }}" class="text-accent hover:underline">{{ __('admin::auth.create_an_account') }}</a>
        </x-admin::auth.links>
    @endif
@endsection
