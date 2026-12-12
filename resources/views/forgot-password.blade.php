{{-- The forgot password page, which sends a reset link. --}}
@extends('admin::layouts.guest')

@section('heading', __('admin::auth.forgot_heading'))

@section('content')
    <x-admin::auth.card :action="route('admin.password.email')">
        <p class="text-sm text-muted">{{ __('admin::auth.forgot_intro') }}</p>

        <x-admin::auth.status />

        <x-admin::auth.input name="email" type="email" :label="__('admin::auth.email')" :value="old('email')" autocomplete="username" autofocus />

        <x-admin::auth.turnstile page="forgot-password" />

        <x-admin::auth.button>{{ __('admin::auth.send_reset_link') }}</x-admin::auth.button>
    </x-admin::auth.card>

    <x-admin::auth.links>
        <a href="{{ route('admin.login') }}" class="text-accent hover:underline">{{ __('admin::auth.back_to_login') }}</a>
    </x-admin::auth.links>
@endsection
