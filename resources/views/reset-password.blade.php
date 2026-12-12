{{-- The reset password page. The emailed reset link opens it. --}}
@extends('admin::layouts.guest')

@section('heading', __('admin::auth.reset_heading'))

@section('content')
    <x-admin::auth.card :action="route('admin.password.update')">
        <input type="hidden" name="token" value="{{ $token }}">

        <x-admin::auth.input name="email" type="email" :label="__('admin::auth.email')" :value="old('email', $email)" autocomplete="username" />
        <x-admin::auth.input name="password" type="password" :label="__('admin::auth.new_password')" autocomplete="new-password" autofocus />
        <x-admin::auth.input name="password_confirmation" type="password" :label="__('admin::auth.confirm_password')" autocomplete="new-password" />

        <x-admin::auth.turnstile page="reset-password" />

        <x-admin::auth.button>{{ __('admin::auth.reset_password') }}</x-admin::auth.button>
    </x-admin::auth.card>

    <x-admin::auth.links>
        <a href="{{ route('admin.login') }}" class="text-accent hover:underline">{{ __('admin::auth.back_to_login') }}</a>
    </x-admin::auth.links>
@endsection
