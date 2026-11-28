{{-- The email verification page. It asks new users to open the emailed link. --}}
@extends('admin::layouts.guest')

@section('heading', __('admin::auth.verify_heading'))

@section('content')
    <x-admin::auth.card>
        <p>{{ __('admin::auth.verify_notice', ['email' => $email]) }}</p>

        <x-admin::auth.status />

        <form method="POST" action="{{ route('admin.verification.send') }}">
            @csrf
            <x-admin::auth.button>{{ __('admin::auth.verify_resend') }}</x-admin::auth.button>
        </form>

        <form method="POST" action="{{ route('admin.logout') }}">
            @csrf
            <button type="submit" class="text-accent hover:underline">{{ __('admin::auth.log_out') }}</button>
        </form>
    </x-admin::auth.card>
@endsection
