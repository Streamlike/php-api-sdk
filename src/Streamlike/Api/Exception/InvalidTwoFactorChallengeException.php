<?php

namespace Streamlike\Api\Exception;

/**
 * The challenge of the second factor opens nothing: unknown, expired or
 * already used. Start again from the login and the password.
 */
class InvalidTwoFactorChallengeException extends InvalidInputException
{
}
