<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\MailDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class PasswordResetLinkController extends Controller
{
    private const NOT_SENT = 'We could not send the email right now. Please try again in a few minutes, or contact us for help.';

    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // A live site that only logs its mail must not say "we have emailed your link". Same answer for every address.
        if (! app()->environment('local', 'testing') && MailDelivery::discardsMessages()) {
            Log::error('password_reset.mail_not_configured');

            return back()->withInput($request->only('email'))->withErrors(['email' => self::NOT_SENT]);
        }

        // We will send the password reset link to this user. Once we have attempted
        // to send the link, we will examine the response then see the message we
        // need to show to the user. Finally, we'll send out a proper response.
        try {
            $status = Password::sendResetLink(
                $request->only('email')
            );
        } catch (TransportExceptionInterface $e) {
            // The mail server refused or could not be reached. Its message can contain the username: log the type only.
            Log::error('password_reset.email_failed', ['exception' => $e::class]);

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => self::NOT_SENT]);
        }

        return $status == Password::RESET_LINK_SENT
                    ? back()->with('status', __($status))
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => __($status)]);
    }
}
