<?php

namespace Streamlike\Api\Exception;

/**
 * HTTP 403 TWO_FACTOR_REQUIRED: the login and the password are right, and the
 * company of the user asks for a second factor. No token yet: go on with
 * Sdk::sendTwoFactorCode() and Sdk::authenticateWithTwoFactor().
 */
class TwoFactorRequiredException extends AuthRequiredException
{
    const METHOD_TOTP = 'totp';
    const METHOD_EMAIL = 'email';
    const METHOD_SMS = 'sms';

    /**
     * @var string
     */
    private $challenge;

    /**
     * @var string[]
     */
    private $methods;

    /**
     * @var bool
     */
    private $recoveryCode;

    /**
     * @var int
     */
    private $expiresIn;

    /**
     * @param string   $challenge    The challenge to send back with the code
     * @param string[] $methods      The second factors of the user: totp, email, sms
     * @param bool     $recoveryCode Whether a recovery code is accepted in place of a code
     * @param int      $expiresIn    The lifetime of the challenge, in seconds
     */
    public function __construct($challenge, array $methods = [], $recoveryCode = false, $expiresIn = 0)
    {
        parent::__construct('TWO_FACTOR_REQUIRED', 403);

        $this->challenge = (string) $challenge;
        $this->methods = array_values($methods);
        $this->recoveryCode = (bool) $recoveryCode;
        $this->expiresIn = (int) $expiresIn;
    }

    /**
     * @return string the challenge, to keep on the server side and to send back as is
     */
    public function getChallenge()
    {
        return $this->challenge;
    }

    /**
     * @return string[] the second factors of the user, among totp (authentication app), email and sms
     */
    public function getMethods()
    {
        return $this->methods;
    }

    /**
     * @return bool whether a recovery code is accepted in place of a code
     */
    public function hasRecoveryCode()
    {
        return $this->recoveryCode;
    }

    /**
     * @return int the lifetime of the challenge, in seconds
     */
    public function getExpiresIn()
    {
        return $this->expiresIn;
    }
}
