<?php

namespace Streamlike\Api\Exception;

/**
 * The code of the second factor is wrong. The challenge still stands: the
 * user may try another code.
 */
class InvalidTwoFactorCodeException extends InvalidInputException
{
}
