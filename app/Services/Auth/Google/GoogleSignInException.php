<?php

namespace App\Services\Auth\Google;

use RuntimeException;

/**
 * A Google sign-in that could not be completed. The message is always safe to show to the customer; `reason` is
 * the code written to the log. Never carries a Google response, authorization code, token or secret.
 */
class GoogleSignInException extends RuntimeException
{
    private const MESSAGES = [
        'disabled' => 'Google Sign-In is not available at the moment. Please sign in with your email and password.',
        'misconfigured' => 'Google Sign-In is not available right now. Please sign in with your email and password.',
        'cancelled' => 'Google sign-in was cancelled. You can try again or sign in with your email and password.',
        'denied' => 'Google did not complete the sign-in. Please try again or sign in with your email and password.',
        'invalid_state' => 'Your Google sign-in expired or was already used. Please try again.',
        'missing_code' => 'Google did not complete the sign-in. Please try again.',
        'expired_code' => 'Your Google sign-in expired. Please try again.',
        'unavailable' => 'We could not reach Google. Please try again in a moment, or sign in with your email and password.',
        'invalid_response' => 'We could not confirm your Google account. Please try again.',
        'email_missing' => 'Your Google account did not share an email address, so we cannot sign you in with it.',
        'email_unverified' => 'The email address of your Google account is not verified. Please verify it with Google first, or sign in with your email and password.',
        'registration_disabled' => 'New accounts cannot be created with Google at the moment. Please create an account with your email address.',
        'suspended' => 'Your account is inactive. Please contact support for help.',
        'not_customer' => 'This account cannot use Google Sign-In. Please sign in with your email and password.',
        'linked_elsewhere' => 'This email address belongs to an account that is connected to a different Google account. Please use that Google account, or sign in with your password.',
        'identity_taken' => 'This Google account is already connected to another customer account.',
        'already_linked' => 'Your account is already connected to a different Google account. Disconnect it first.',
        'wrong_account' => 'That is not the Google account connected to your profile. Please choose the connected one.',
        'session_changed' => 'You were signed out or changed accounts while Google was open. Please try again.',
        'link_expired' => 'For your security, the request to connect Google expired. Please sign in with Google again.',
    ];

    /** @param string|null $providerError Google's short error code (e.g. invalid_client), for the log and admins only */
    public function __construct(public readonly string $reason, public readonly ?string $providerError = null)
    {
        parent::__construct(self::MESSAGES[$reason] ?? self::MESSAGES['denied']);
    }
}
