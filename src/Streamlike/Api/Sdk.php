<?php

namespace Streamlike\Api;

if (!class_exists('Streamlike\Api\Exception\Exception')) {
    require_once __DIR__.'/Exception/Exception.php';
    require_once __DIR__.'/Exception/AuthException.php';
    require_once __DIR__.'/Exception/AuthMethodException.php';
    require_once __DIR__.'/Exception/AuthRequiredException.php';
    require_once __DIR__.'/Exception/InvalidInputException.php';
    require_once __DIR__.'/Exception/ApiErrorException.php';
    require_once __DIR__.'/Exception/TooManyAttemptsException.php';
    require_once __DIR__.'/Exception/TwoFactorRequiredException.php';
    require_once __DIR__.'/Exception/TwoFactorCodeNotSentException.php';
    require_once __DIR__.'/Exception/InvalidTwoFactorCodeException.php';
    require_once __DIR__.'/Exception/InvalidTwoFactorChallengeException.php';
}

use Streamlike\Api\Exception\Exception;
use Streamlike\Api\Exception\AuthException;
use Streamlike\Api\Exception\AuthRequiredException;
use Streamlike\Api\Exception\InvalidInputException;
use Streamlike\Api\Exception\ApiErrorException;
use Streamlike\Api\Exception\TooManyAttemptsException;
use Streamlike\Api\Exception\TwoFactorRequiredException;
use Streamlike\Api\Exception\TwoFactorCodeNotSentException;
use Streamlike\Api\Exception\InvalidTwoFactorCodeException;
use Streamlike\Api\Exception\InvalidTwoFactorChallengeException;

class Sdk
{
    private $token;
    private $host = 'https://api.streamlike.com/';
    private $isAuthenticating = false;

    /**
     * @param string $token The API token
     */
    public function __construct($token = null)
    {
        if (null !== $token && !is_string($token)) {
            throw new \InvalidArgumentException('Invalid token');
        }

        $this->token = $token;
    }

    /**
     * @return null|string
     */
    public function getToken()
    {
        return $this->token;
    }

    /**
     * @param null|string $token
     *
     * @return Sdk
     */
    public function setToken($token)
    {
        $this->token = $token;

        return $this;
    }

    /**
     * @param string $host
     *
     * @return Sdk
     */
    public function setHost($host)
    {
        if (false === filter_var($host, FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('Invalid host provided');
        } elseif ('/' !== substr($host, -1)) {
            $host .= '/';
        }

        $this->host = $host;

        return $this;
    }

    /**
     * API authentication.
     *
     * @param string $login    A login
     * @param string $password A password
     *
     * @return array the session token: ['token' => ..., 'expiration' => ...]
     *
     * @throws TwoFactorRequiredException when the company of the user asks for a second factor:
     *                                    go on with sendTwoFactorCode() and authenticateWithTwoFactor()
     * @throws InvalidInputException      on a wrong login or password
     * @throws TooManyAttemptsException   after too many failed attempts
     * @throws \Exception
     */
    public function authenticate($login, $password)
    {
        return $this->openSession('authent/token/unique', [
            'login' => $login,
            'password' => $password,
        ]);
    }

    /**
     * Sends the code of a second factor, by e-mail or by SMS.
     *
     * Nothing to send for the authentication app ("totp") nor for a recovery
     * code: give those straight to authenticateWithTwoFactor().
     *
     * @param string $challenge The challenge of the TwoFactorRequiredException
     * @param string $method    "email" or "sms", one of the methods of the TwoFactorRequiredException
     *
     * @return bool true once the code is sent
     *
     * @throws InvalidTwoFactorChallengeException when the challenge is expired or used: start again from authenticate()
     * @throws InvalidInputException              when the method is not offered to this user
     * @throws TooManyAttemptsException           after too many codes sent or tried
     * @throws TwoFactorCodeNotSentException      when the e-mail or the SMS could not be sent
     * @throws \Exception
     */
    public function sendTwoFactorCode($challenge, $method)
    {
        if (null !== $this->token) {
            throw new \LogicException('SDK is already authenticated');
        }

        try {
            $this->isAuthenticating = true;
            $this->call('authent/two-factor/code', 'POST', [
                'challenge' => $challenge,
                'method' => $method,
            ]);
            $this->isAuthenticating = false;
        } catch (\Exception $e) {
            $this->isAuthenticating = false;
            throw $e;
        }

        return true;
    }

    /**
     * API authentication, second step: the challenge and a code of the second factor.
     *
     * The code is the one sent by sendTwoFactorCode(), the current code of the
     * authentication app, or a recovery code.
     *
     * @param string $challenge The challenge of the TwoFactorRequiredException
     * @param string $code      The code given by the user
     *
     * @return array the session token, as authenticate() returns it
     *
     * @throws InvalidTwoFactorCodeException      on a wrong code: the challenge still stands, try again
     * @throws InvalidTwoFactorChallengeException when the challenge is expired or used: start again from authenticate()
     * @throws TooManyAttemptsException           after too many wrong codes
     * @throws \Exception
     */
    public function authenticateWithTwoFactor($challenge, $code)
    {
        return $this->openSession('authent/two-factor/token', [
            'challenge' => $challenge,
            'code' => $code,
        ]);
    }

    /**
     * Gets a unique token from a sign-in route, then trades it for a session token.
     *
     * @param string $path A route that answers a unique token
     * @param array  $args Its arguments
     *
     * @return array
     *
     * @throws \Exception
     */
    private function openSession($path, array $args)
    {
        if (null !== $this->token) {
            throw new \LogicException('SDK is already authenticated');
        }

        // get unique token
        try {
            $this->isAuthenticating = true;
            $result = $this->call($path, 'POST', $args);

            $this->isAuthenticating = false;
            $this->token = $result['token'];
        } catch (\Exception $e) {
            $this->isAuthenticating = false;
            throw $e;
        }

        // get session token
        $result = $this->call('authent/token/session', 'POST');

        $this->token = $result['token'];

        return $result;
    }

    /**
     * API call.
     *
     * @param string $path  An API module
     * @param string $verb  Request type: POST, PATCH, GET, DELETE
     * @param array  $args  An array of arguments
     * @param array  $files An array of files [['
     *
     * @return array|bool true on empty result or an array of data
     *
     * @throws Exception
     */
    public function call($path, $verb = 'GET', array $args = [], array $files = [])
    {
        $verb = strtoupper($verb);

        if (!$this->isAuthenticating && empty($this->token)) {
            throw new AuthException('No token');
        } elseif (!in_array($verb, ['POST', 'PATCH', 'GET', 'DELETE'])) {
            throw new \InvalidArgumentException('Invalid HTTP method');
        } elseif (!in_array($verb, ['POST', 'PATCH']) && !empty($files)) {
            throw new \InvalidArgumentException('Files can only be uploaded with POST or PATCH method');
        }

        list($httpStatus, $response, $headers) = $this->doCall($path, $verb, $args, $files);

        return self::parseResponse($httpStatus, $response, $headers);
    }

    /**
     * Initialize a cURL handler.
     *
     * @param string $path  An API module
     * @param string $verb  Request type: POST, PUT, GET, DELETE
     * @param array  $args  An array of arguments
     * @param array  $files List of file to send in multipart
     *
     * @return array The http status code, the response string, and the response headers (lowercase names)
     *
     * @throws Exception
     */
    private function doCall($path, $verb, array $args, array $files)
    {
        $options = $this->prepareRequest($path, $verb, $args, $files);

        $ch = curl_init();
        curl_setopt_array($ch, $options);

        $response = curl_exec($ch);

        $httpStatus = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (false === $response) {
            $e = new Exception(curl_error($ch), curl_errno($ch));
            curl_close($ch);
            throw $e;
        }

        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        return [
            $httpStatus,
            (string) substr($response, $headerSize),
            self::parseHeaders(substr($response, 0, $headerSize)),
        ];
    }

    /**
     * @throws Exception
     */
    private function prepareRequest($path, $verb, array $args, array $files)
    {
        if ($isMultipart = !empty($files)) {
            $verb = 'POST';
        }
        $hasPayload = 'POST' === $verb || 'PATCH' === $verb;

        $headers = [
            'Accept: application/json',
        ];
        if (null !== $this->token) {
            $headers[] = 'X-Streamlike-Authorization: streamlikeAuth token="'.$this->token.'"';
        }

        if (!$isMultipart) {
            $headers[] = 'Content-type: application/json';
        }

        $options = [
            CURLOPT_URL => $this->host.$path,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
        ];

        if ('POST' === $verb) {
            $options[CURLOPT_POST] = true;
        } elseif ('PATCH' === $verb) {
            $options[CURLOPT_CUSTOMREQUEST] = 'PATCH';
        } elseif ('DELETE' === $verb) {
            $options[CURLOPT_CUSTOMREQUEST] = 'DELETE';
        } else { // GET
            if (count($args) > 0) {
                $options[CURLOPT_URL] .= (false === strpos($options[CURLOPT_URL], '?') ? '?' : '').http_build_query($args);
            }
        }

        if ($hasPayload) {
            $options[CURLOPT_POSTFIELDS] = self::buildPayload($args, $files);
        }

        return $options;
    }

    /**
     * @param array $args
     * @param array $files
     *
     * @return string
     *
     * @throws Exception
     */
    private static function buildPayload(array $args, array $files)
    {
        if (!empty($files)) {
            $payload = [];

            if (!empty($args)) {
                $payload['resource'] = json_encode($args);
            }

            $flattenedFiles = self::arrayToForm($files);

            foreach ($flattenedFiles as $inputName => $filePath) {
                if (!file_exists($filePath)) {
                    throw new Exception('Multipart: could not find file.');
                }

                $payload[$inputName] = new \CURLFile($filePath);
            }

            return $payload;
        }

        return json_encode($args);
    }

    /**
     * @param int    $httpStatus
     * @param string $response
     * @param array  $headers    The response headers, by lowercase name
     *
     * @return bool|mixed
     *
     * @throws AuthRequiredException
     * @throws Exception
     * @throws InvalidInputException
     */
    private static function parseResponse($httpStatus, $response, array $headers = [])
    {
        if (401 === $httpStatus || 403 === $httpStatus) {
            $result = \json_decode($response, true);

            if (403 === $httpStatus
                && is_array($result)
                && isset($result['message'], $result['data']['challenge'])
                && 'TWO_FACTOR_REQUIRED' === $result['message']
                && is_string($result['data']['challenge'])
            ) {
                $data = $result['data'];

                throw new TwoFactorRequiredException(
                    $data['challenge'],
                    isset($data['methods']) && is_array($data['methods']) ? $data['methods'] : [],
                    !empty($data['recovery_code']),
                    isset($data['expires_in']) ? (int) $data['expires_in'] : 0
                );
            }

            throw new AuthRequiredException($httpStatus, $httpStatus);
        } elseif (400 === $httpStatus) { // invalid input
            $result = \json_decode($response, true);

            $message = is_array($result) && array_key_exists('message', $result) ? $result['message'] : $httpStatus;
            $errors = isset($result['data']['errors']) && is_array($result['data']['errors']) ? $result['data']['errors'] : [];

            if (in_array('INVALID_TWO_FACTOR_CHALLENGE', $errors, true)) {
                throw new InvalidTwoFactorChallengeException($message, $errors);
            } elseif (in_array('INVALID_TWO_FACTOR_CODE', $errors, true)) {
                throw new InvalidTwoFactorCodeException($message, $errors);
            }

            throw new InvalidInputException($message, $errors);
        } elseif ($httpStatus >= 400) {
            $result = \json_decode($response, true);

            $message = $httpStatus < 500 ? 'Invalid request' : 'Server error';
            $apiMessage = is_array($result) && isset($result['message']) && is_string($result['message']) ? $result['message'] : null;
            $data = is_array($result) && isset($result['data']) ? $result['data'] : null;
            $retryAfter = self::parseRetryAfter($headers);

            if (429 === $httpStatus) {
                throw new TooManyAttemptsException($message, $httpStatus, $apiMessage, $data, $retryAfter);
            } elseif (502 === $httpStatus && 'CODE_NOT_SENT' === $apiMessage) {
                throw new TwoFactorCodeNotSentException($message, $httpStatus, $apiMessage, $data, $retryAfter);
            }

            throw new ApiErrorException($message, $httpStatus, $apiMessage, $data, $retryAfter);
        } elseif (204 === $httpStatus) { // empty response
            return true;
        }

        $data = \json_decode($response, true);

        if (null === $data) {
            throw new Exception("Error while decoding response, original response:\n".print_r($response, true));
        }

        return $data;
    }

    /**
     * @param string $rawHeaders The header blocks of a response, as cURL gives them
     *
     * @return array The headers of the last block (the final response), by lowercase name
     */
    private static function parseHeaders($rawHeaders)
    {
        $headers = [];

        foreach (preg_split('/\r?\n/', (string) $rawHeaders) as $line) {
            if (0 === strpos($line, 'HTTP/')) {
                // a new block (100 Continue, a proxy): only the last one counts
                $headers = [];
            } elseif (false !== $pos = strpos($line, ':')) {
                $headers[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }

        return $headers;
    }

    /**
     * @param array $headers The response headers, by lowercase name
     *
     * @return null|int The Retry-After header in seconds, null when absent or unreadable
     */
    private static function parseRetryAfter(array $headers)
    {
        if (!isset($headers['retry-after']) || '' === $headers['retry-after']) {
            return null;
        }

        $value = $headers['retry-after'];

        if (ctype_digit($value)) {
            return (int) $value;
        }

        // the other form of the header: an HTTP date
        $date = strtotime($value);

        return false === $date ? null : max(0, $date - time());
    }

    // ------ TOOLS ------ \\

    private static function arrayToForm(array $values, array &$result = [], $previous = null)
    {
        foreach ($values as $key => $value) {
            $currentKey = null === $previous ? $key : $previous.'['.$key.']';
            if (is_array($value)) {
                self::arrayToForm($value, $result, $currentKey);
            } else {
                $result[$currentKey] = $value;
            }
        }

        return $result;
    }
}