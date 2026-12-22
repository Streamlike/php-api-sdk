<?php

namespace Streamlike\Api\Exception;

class InvalidInputException extends Exception
{
    /**
     * @var array
     */
    private $errors;

    /**
     * @param string          $message
     * @param array           $errors
     * @param null|\Exception $previous
     */
    public function __construct($message, array $errors = [], $previous = null)
    {
        parent::__construct($message, 400, $previous);

        $this->errors = $errors;
    }

    /**
     * @return array
     */
    public function getErrors()
    {
        return $this->errors;
    }
}
