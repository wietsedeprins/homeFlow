<?php

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Replaces Fortify's response for an unknown e-mail address, so the reset form never reveals
 * whether an account exists. Throttling errors are still shown.
 */
class PasswordResetLinkRequestedResponse implements FailedPasswordResetLinkRequestResponse
{
    public function __construct(private readonly string $status) {}

    public function toResponse($request): Response
    {
        if ($this->status === Password::INVALID_USER) {
            $message = __('passwords.sent');

            return $request->wantsJson()
                ? new JsonResponse(['message' => $message], 200)
                : back()->with('status', $message);
        }

        throw ValidationException::withMessages(['email' => [__($this->status)]]);
    }
}
