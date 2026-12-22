<?php

namespace Streamlike\Api\Exception;

/**
 * An error answered by the API, with what the API said about it.
 *
 * getMessage() stays the generic one ("Invalid request" for a 4xx, "Server
 * error" for a 5xx) and getCode() the HTTP status; getApiMessage() is the
 * "message" of the response body (TOO_MANY_ATTEMPTS, CODE_NOT_SENT, ...).
 */
class ApiErrorException extends Exception
{
    /**
     * @var null|string
     */
    private $apiMessage;

    /**
     * @var mixed
     */
    private $data;

    /**
     * @var null|int
     */
    private $retryAfter;

    /**
     * @param string      $message    The generic message
     * @param int         $httpStatus The HTTP status of the response
     * @param null|string $apiMessage The "message" of the response body
     * @param mixed       $data       The "data" of the response body
     * @param null|int    $retryAfter The Retry-After header, in seconds
     */
    public function __construct($message, $httpStatus, $apiMessage = null, $data = null, $retryAfter = null)
    {
        parent::__construct($message, $httpStatus);

        $this->apiMessage = $apiMessage;
        $this->data = $data;
        $this->retryAfter = $retryAfter;
    }

    /**
     * @return null|string the "message" of the response body, null when the body had none
     */
    public function getApiMessage()
    {
        return $this->apiMessage;
    }

    /**
     * @return mixed the "data" of the response body, null when the body had none
     */
    public function getData()
    {
        return $this->data;
    }

    /**
     * @return null|int the number of seconds to wait before the next call, null when the API gave none
     */
    public function getRetryAfter()
    {
        return $this->retryAfter;
    }
}
