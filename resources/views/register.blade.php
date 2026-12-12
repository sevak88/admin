{{-- The registration page. It is shown only when registration is on. --}}
@extends('admin::layouts.guest')

@section('heading', __('admin::auth.register_heading'))

@section('content')
    <x-admin::auth.card :action="route('admin.register.store')">
        <x-admin::auth.input name="name" :label="__('admin::auth.name')" :value="old('name')" autocomplete="name" autofocus />
        <x-admin::auth.input name="email" type="email" :label="__('admin::auth.email')" :value="old('email')" autocomplete="username" />
        <x-admin::auth.input name="password" type="password" :label="__('admin::auth.password')" autocomplete="new-password" />
        <x-admin::auth.input name="password_confirmation" type="password" :label="__('admin::auth.confirm_password')" autocomplete="new-password" />

        <x-admin::auth.turnstile page="register" />

        <x-admin::auth.button>{{ __('admin::auth.create_account') }}</x-admin::auth.button>
    </x-admin::auth.card>

    <x-admin::auth.links>
        {{ __('admin::auth.have_account') }} <a href="{{ route('admin.login') }}" class="text-accent hover:underline">{{ __('admin::auth.log_in') }}</a>
    </x-admin::auth.links>
@endsection
