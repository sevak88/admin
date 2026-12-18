<?php

namespace WebtopUs\Admin\Http\Controllers;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController
{
    public function notice(Request $request, ViewFactory $views): View|RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof MustVerifyEmail || $user->hasVerifiedEmail()) {
            return redirect()->route('admin.app');
        }

        return $views->make('admin::verify-email', ['email' => $user->getEmailForVerification()]);
    }

    /**
     * Verify from the signed link, which also works in a browser that is not logged in.
     */
    public function verify(string $id, string $hash): RedirectResponse
    {
        /** @var class-string<Model> $userModel */
        $userModel = config('admin.user_model');

        $user = $userModel::query()->findOrFail($id);

        abort_unless($user instanceof MustVerifyEmail, 404);
        abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash), 403);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return redirect()->route('admin.app');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof MustVerifyEmail || $user->hasVerifiedEmail()) {
            return redirect()->route('admin.app');
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', __('admin::auth.verify_resent'));
    }
}
