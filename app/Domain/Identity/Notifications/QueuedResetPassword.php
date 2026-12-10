<?php

namespace App\Domain\Identity\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Laravel's password reset mail, sent through the queue. Besides not blocking on the mail
 * provider, this makes the "forgot password" response equally fast for known and unknown
 * addresses, so response times do not reveal which addresses have an account.
 */
class QueuedResetPassword extends ResetPassword implements ShouldQueue
{
    use Queueable;
}
