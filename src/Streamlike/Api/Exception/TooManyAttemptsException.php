<?php

namespace Streamlike\Api\Exception;

/**
 * HTTP 429: too many failed attempts, codes or requests. getApiMessage() tells
 * which (TOO_MANY_ATTEMPTS, TOO_MANY_CODES, TOO_MANY_REQUESTS) and
 * getRetryAfter() how many seconds to wait.
 */
class TooManyAttemptsException extends ApiErrorException
{
}
