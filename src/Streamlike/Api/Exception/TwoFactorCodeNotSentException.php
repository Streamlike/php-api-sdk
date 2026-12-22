<?php

namespace Streamlike\Api\Exception;

/**
 * HTTP 502 CODE_NOT_SENT: the e-mail or the SMS of the second factor could not
 * be sent. The challenge still stands: send again, or use another method.
 */
class TwoFactorCodeNotSentException extends ApiErrorException
{
}
