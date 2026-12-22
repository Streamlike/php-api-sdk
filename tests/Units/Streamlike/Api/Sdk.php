<?php

namespace Tests\Units\Streamlike\Api;

use atoum\atoum;
use Streamlike\Api\Sdk as Tested;

class Sdk extends atoum\test
{
    public function testInstance()
    {
        $this
            ->given($this->newTestedInstance)
            ->then
            ->object($this->newTestedInstance)
                ->isInstanceOfTestedClass()
        ;
    }

    public function testTokenInit()
    {
        $this
            ->variable($this->newTestedInstance->getToken())
                ->isNull()
            ->exception(function () {
                new Tested(123);
            })->isInstanceOf('\InvalidArgumentException')
        ;

        $tested = new Tested('mytoken');
        $this
            ->string($tested->getToken())
                ->isIdenticalTo('mytoken')
        ;
    }

    public function testHostInit()
    {
        $class = new \ReflectionClass('Streamlike\Api\Sdk');
        $property = $class->getProperty('host');
        $property->setAccessible(true);

        $tested = new Tested();
        $this
            ->string($property->getValue($tested))
                ->isIdenticalTo('https://api.streamlike.com/')
            ->exception(function () use ($tested) {
                $tested->setHost(null);
            })->isInstanceOf('\InvalidArgumentException')
            ->exception(function () use ($tested) {
                $tested->setHost('plop');
            })->isInstanceOf('\InvalidArgumentException')
            ->exception(function () use ($tested) {
                $tested->setHost(1234);
            })->isInstanceOf('\InvalidArgumentException')
            ->variable($tested->setHost('http://plop.streamlike.com/'))
                ->isIdenticalTo($tested)
            ->string($property->getValue($tested))
                ->isIdenticalTo('http://plop.streamlike.com/')
            ->variable($tested->setHost('http://plop2.streamlike.com'))
                ->isIdenticalTo($tested)
            ->string($property->getValue($tested))
                ->isIdenticalTo('http://plop2.streamlike.com/')
        ;
    }

    public function testBuildPayload()
    {
        $class = new \ReflectionClass('Streamlike\Api\Sdk');
        $method = $class->getMethod('buildPayload');
        $method->setAccessible(true);

        $existingFilePath = __DIR__.'/../../../fixtures/text.txt';

        $this
            ->string($method->invoke(null, [], []))
                ->isIdenticalTo('[]')
            ->string($method->invoke(null, ['plop' => 'toto'], []))
                ->isIdenticalTo('{"plop":"toto"}')

            // with files
            ->exception(function () use ($method) {
                $method->invoke(null, [], ['plop' => '/tmp/coucou']);
            })
                ->isInstanceOf('\Streamlike\Api\Exception\Exception')
        ;

        // files travel as CURLFile, and the arguments as the JSON of "resource"
        $payload = $method->invoke(null, [], ['plop' => $existingFilePath]);
        $this
            ->array($payload)
                ->hasSize(1)
            ->object($payload['plop'])
                ->isInstanceOf('\CURLFile')
            ->string($payload['plop']->getFilename())
                ->isIdenticalTo($existingFilePath)
        ;

        $payload = $method->invoke(null, ['name' => 'via sdk'], ['plop' => $existingFilePath, 'toto' => ['tata' => $existingFilePath]]);
        $this
            ->array($payload)
                ->hasSize(3)
            ->string($payload['resource'])
                ->isIdenticalTo('{"name":"via sdk"}')
            ->object($payload['toto[tata]'])
                ->isInstanceOf('\CURLFile')
        ;
    }

    public function testParseResponse()
    {
        $class = new \ReflectionClass('Streamlike\Api\Sdk');
        $method = $class->getMethod('parseResponse');
        $method->setAccessible(true);

        $this
            ->exception(function () use ($method) {
                $method->invoke(null,
                    401, ''
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\AuthRequiredException')
                ->hasCode(401)
                ->hasMessage(401)
            ->exception(function () use ($method) {
                $method->invoke(null,
                    403, ''
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\AuthRequiredException')
                ->hasCode(403)
                ->hasMessage(403)
            ->exception(function () use ($method) {
                $method->invoke(null,
                    400, ''
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\InvalidInputException')
                ->hasCode(400)
                ->hasMessage(400)
                ->array($this->exception->getErrors())
                    ->isEmpty()
            ->exception(function () use ($method) {
                $method->invoke(null,
                    400, '{"message": "plop", "data": {"errors": ["TOTO", "TATA"]}}'
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\InvalidInputException')
                ->hasCode(400)
                ->hasMessage('plop')
                ->array($this->exception->getErrors())
                    ->isIdenticalTo(['TOTO', 'TATA'])
            ->exception(function () use ($method) {
                $method->invoke(null,
                    407, ''
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\Exception')
                ->hasCode(407)
                ->hasMessage('Invalid request')
            ->exception(function () use ($method) {
                $method->invoke(null,
                    500, ''
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\Exception')
                ->hasCode(500)
                ->hasMessage('Server error')
            ->exception(function () use ($method) {
                $method->invoke(null,
                    403, '{"message":"ACCESS_DENIED","data":null}'
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\AuthRequiredException')
                ->isNotInstanceOf('Streamlike\Api\Exception\TwoFactorRequiredException')
                ->hasCode(403)
                ->hasMessage(403)
            ->exception(function () use ($method) {
                $method->invoke(null,
                    403, '{"message":"TWO_FACTOR_REQUIRED","data":{"challenge":"c0ffee","methods":["totp","email","sms"],"recovery_code":true,"expires_in":600}}'
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\TwoFactorRequiredException')
                ->isInstanceOf('Streamlike\Api\Exception\AuthRequiredException')
                ->hasCode(403)
                ->hasMessage('TWO_FACTOR_REQUIRED')
                ->string($this->exception->getChallenge())
                    ->isIdenticalTo('c0ffee')
                ->array($this->exception->getMethods())
                    ->isIdenticalTo(['totp', 'email', 'sms'])
                ->boolean($this->exception->hasRecoveryCode())
                    ->isTrue()
                ->integer($this->exception->getExpiresIn())
                    ->isIdenticalTo(600)
            ->exception(function () use ($method) {
                $method->invoke(null,
                    400, '{"message":"INVALID_FORM","data":{"errors":["INVALID_TWO_FACTOR_CODE"]}}'
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\InvalidTwoFactorCodeException')
                ->isInstanceOf('Streamlike\Api\Exception\InvalidInputException')
                ->hasCode(400)
                ->hasMessage('INVALID_FORM')
                ->array($this->exception->getErrors())
                    ->isIdenticalTo(['INVALID_TWO_FACTOR_CODE'])
            ->exception(function () use ($method) {
                $method->invoke(null,
                    400, '{"message":"INVALID_FORM","data":{"errors":["INVALID_TWO_FACTOR_CHALLENGE"]}}'
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\InvalidTwoFactorChallengeException')
                ->isInstanceOf('Streamlike\Api\Exception\InvalidInputException')
                ->hasCode(400)
            ->exception(function () use ($method) {
                $method->invoke(null,
                    400, '{"message":"METHOD_NOT_OFFERED","data":null}'
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\InvalidInputException')
                ->hasMessage('METHOD_NOT_OFFERED')
            ->exception(function () use ($method) {
                $method->invoke(null,
                    429, '{"message":"TOO_MANY_CODES","data":null}', ['retry-after' => '42']
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\TooManyAttemptsException')
                ->isInstanceOf('Streamlike\Api\Exception\ApiErrorException')
                ->hasCode(429)
                ->hasMessage('Invalid request')
                ->string($this->exception->getApiMessage())
                    ->isIdenticalTo('TOO_MANY_CODES')
                ->integer($this->exception->getRetryAfter())
                    ->isIdenticalTo(42)
            ->exception(function () use ($method) {
                $method->invoke(null,
                    429, ''
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\TooManyAttemptsException')
                ->variable($this->exception->getApiMessage())
                    ->isNull()
                ->variable($this->exception->getRetryAfter())
                    ->isNull()
            ->exception(function () use ($method) {
                $method->invoke(null,
                    502, '{"message":"CODE_NOT_SENT","data":null}'
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\TwoFactorCodeNotSentException')
                ->hasCode(502)
                ->hasMessage('Server error')
            ->exception(function () use ($method) {
                $method->invoke(null,
                    503, '{"message":"SERVICE_UNAVAILABLE","data":null}', ['retry-after' => '30']
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\ApiErrorException')
                ->isNotInstanceOf('Streamlike\Api\Exception\TooManyAttemptsException')
                ->hasCode(503)
                ->hasMessage('Server error')
                ->string($this->exception->getApiMessage())
                    ->isIdenticalTo('SERVICE_UNAVAILABLE')
                ->integer($this->exception->getRetryAfter())
                    ->isIdenticalTo(30)
            ->boolean($method->invoke(null, 204, ''))
                ->isTrue()
            ->array($method->invoke(null, 200, '{"plop": "toto"}'))
                ->isIdenticalTo([
                    'plop' => 'toto',
                ])
            ->exception(function () use ($method) {
                $method->invoke(null,
                    200, 'coucou'
                );
            })
                ->isInstanceOf('Streamlike\Api\Exception\Exception')
        ;
    }

    public function testParseHeaders()
    {
        $class = new \ReflectionClass('Streamlike\Api\Sdk');
        $parseHeaders = $class->getMethod('parseHeaders');
        $parseHeaders->setAccessible(true);
        $parseRetryAfter = $class->getMethod('parseRetryAfter');
        $parseRetryAfter->setAccessible(true);

        $this
            ->array($parseHeaders->invoke(null, "HTTP/1.1 100 Continue\r\nX-First: 1\r\n\r\nHTTP/1.1 429 Too Many Requests\r\nRetry-After: 12\r\nContent-Type: application/json\r\n\r\n"))
                ->isIdenticalTo(['retry-after' => '12', 'content-type' => 'application/json'])
            ->array($parseHeaders->invoke(null, ''))
                ->isEmpty()
            ->integer($parseRetryAfter->invoke(null, ['retry-after' => '12']))
                ->isIdenticalTo(12)
            ->variable($parseRetryAfter->invoke(null, []))
                ->isNull()
            ->variable($parseRetryAfter->invoke(null, ['retry-after' => 'soon']))
                ->isNull()
            ->integer($parseRetryAfter->invoke(null, ['retry-after' => gmdate('D, d M Y H:i:s', time() + 120).' GMT']))
                ->isGreaterThan(110)
                ->isLessThanOrEqualTo(120)
            ->integer($parseRetryAfter->invoke(null, ['retry-after' => 'Wed, 21 Oct 2015 07:28:00 GMT']))
                ->isIdenticalTo(0)
        ;
    }

    public function testAuthenticate()
    {
        $requests = $this->stubCurl([
            [200, [], '{"token":"unique","expiration":"2030-01-01 00:00:00+0000"}'],
            [201, [], '{"token":"session","expiration":"2030-01-02 00:00:00+0000"}'],
        ]);

        $tested = new Tested();
        $this
            ->array($tested->authenticate('john', 'secret'))
                ->isIdenticalTo(['token' => 'session', 'expiration' => '2030-01-02 00:00:00+0000'])
            ->string($tested->getToken())
                ->isIdenticalTo('session')
            ->integer(count($requests))
                ->isIdenticalTo(2)
            ->string($requests[0][CURLOPT_URL])
                ->isIdenticalTo('https://api.streamlike.com/authent/token/unique')
            ->string($requests[0][CURLOPT_POSTFIELDS])
                ->isIdenticalTo('{"login":"john","password":"secret"}')
            ->boolean($requests[0][CURLOPT_HEADER])
                ->isTrue()
            ->string($requests[1][CURLOPT_URL])
                ->isIdenticalTo('https://api.streamlike.com/authent/token/session')
            ->array($requests[1][CURLOPT_HTTPHEADER])
                ->contains('X-Streamlike-Authorization: streamlikeAuth token="unique"')
            ->exception(function () use ($tested) {
                $tested->authenticate('john', 'secret');
            })
                ->isInstanceOf('\LogicException')
        ;
    }

    public function testAuthenticateWithWrongPassword()
    {
        $this->stubCurl([
            [400, [], '{"message":"INVALID_FORM","data":{"errors":["INVALID_LOGIN_PASSWORD"]}}'],
            [429, ['Retry-After: 900'], '{"message":"TOO_MANY_ATTEMPTS","data":null}'],
        ]);

        $tested = new Tested();
        $this
            ->exception(function () use ($tested) {
                $tested->authenticate('john', 'wrong');
            })
                ->isInstanceOf('Streamlike\Api\Exception\InvalidInputException')
                ->array($this->exception->getErrors())
                    ->isIdenticalTo(['INVALID_LOGIN_PASSWORD'])
            ->variable($tested->getToken())
                ->isNull()
            ->exception(function () use ($tested) {
                $tested->authenticate('john', 'wrong');
            })
                ->isInstanceOf('Streamlike\Api\Exception\TooManyAttemptsException')
                ->isInstanceOf('Streamlike\Api\Exception\Exception')
                ->hasCode(429)
                ->hasMessage('Invalid request')
                ->string($this->exception->getApiMessage())
                    ->isIdenticalTo('TOO_MANY_ATTEMPTS')
                ->integer($this->exception->getRetryAfter())
                    ->isIdenticalTo(900)
        ;
    }

    public function testTwoFactorSignIn()
    {
        $requests = $this->stubCurl([
            [403, [], '{"message":"TWO_FACTOR_REQUIRED","data":{"challenge":"c0ffee","methods":["email","sms"],"recovery_code":false,"expires_in":600}}'],
            [204, [], ''],
            [400, [], '{"message":"INVALID_FORM","data":{"errors":["INVALID_TWO_FACTOR_CODE"]}}'],
            [200, [], '{"token":"unique","expiration":"2030-01-01 00:00:00+0000"}'],
            [201, [], '{"token":"session","expiration":"2030-01-02 00:00:00+0000"}'],
        ]);

        $tested = new Tested();
        $this
            // a caller that knows nothing of the second factor still gets its AuthRequiredException
            ->exception(function () use ($tested) {
                $tested->authenticate('john', 'secret');
            })
                ->isInstanceOf('Streamlike\Api\Exception\AuthRequiredException')
                ->isInstanceOf('Streamlike\Api\Exception\TwoFactorRequiredException')
                ->hasCode(403)
                ->string($this->exception->getChallenge())
                    ->isIdenticalTo('c0ffee')
                ->array($this->exception->getMethods())
                    ->isIdenticalTo(['email', 'sms'])
                ->boolean($this->exception->hasRecoveryCode())
                    ->isFalse()
                ->integer($this->exception->getExpiresIn())
                    ->isIdenticalTo(600)
            ->variable($tested->getToken())
                ->isNull()

            ->boolean($tested->sendTwoFactorCode('c0ffee', 'email'))
                ->isTrue()
            ->string($requests[1][CURLOPT_URL])
                ->isIdenticalTo('https://api.streamlike.com/authent/two-factor/code')
            ->string($requests[1][CURLOPT_POSTFIELDS])
                ->isIdenticalTo('{"challenge":"c0ffee","method":"email"}')
            ->variable($tested->getToken())
                ->isNull()

            // a wrong code leaves the challenge standing
            ->exception(function () use ($tested) {
                $tested->authenticateWithTwoFactor('c0ffee', '000000');
            })
                ->isInstanceOf('Streamlike\Api\Exception\InvalidTwoFactorCodeException')
            ->variable($tested->getToken())
                ->isNull()

            ->array($tested->authenticateWithTwoFactor('c0ffee', '123456'))
                ->isIdenticalTo(['token' => 'session', 'expiration' => '2030-01-02 00:00:00+0000'])
            ->string($tested->getToken())
                ->isIdenticalTo('session')
            ->string($requests[3][CURLOPT_URL])
                ->isIdenticalTo('https://api.streamlike.com/authent/two-factor/token')
            ->string($requests[3][CURLOPT_POSTFIELDS])
                ->isIdenticalTo('{"challenge":"c0ffee","code":"123456"}')
            ->string($requests[4][CURLOPT_URL])
                ->isIdenticalTo('https://api.streamlike.com/authent/token/session')
            ->array($requests[4][CURLOPT_HTTPHEADER])
                ->contains('X-Streamlike-Authorization: streamlikeAuth token="unique"')

            ->exception(function () use ($tested) {
                $tested->sendTwoFactorCode('c0ffee', 'email');
            })
                ->isInstanceOf('\LogicException')
            ->exception(function () use ($tested) {
                $tested->authenticateWithTwoFactor('c0ffee', '123456');
            })
                ->isInstanceOf('\LogicException')
        ;
    }

    public function testTwoFactorErrors()
    {
        $this->stubCurl([
            [400, [], '{"message":"INVALID_FORM","data":{"errors":["INVALID_TWO_FACTOR_CHALLENGE"]}}'],
            [400, [], '{"message":"METHOD_NOT_OFFERED","data":null}'],
            [429, ['Retry-After: 540'], '{"message":"TOO_MANY_CODES","data":null}'],
            [502, [], '{"message":"CODE_NOT_SENT","data":null}'],
            [503, ['Retry-After: 30'], '{"message":"SERVICE_UNAVAILABLE","data":null}'],
            [400, [], '{"message":"INVALID_FORM","data":{"errors":["INVALID_TWO_FACTOR_CHALLENGE"]}}'],
            [429, ['Retry-After: 1'], '{"message":"TOO_MANY_CODES","data":null}'],
        ]);

        $tested = new Tested();
        $send = function () use ($tested) {
            $tested->sendTwoFactorCode('c0ffee', 'sms');
        };
        $verify = function () use ($tested) {
            $tested->authenticateWithTwoFactor('c0ffee', '123456');
        };

        $this
            ->exception($send)
                ->isInstanceOf('Streamlike\Api\Exception\InvalidTwoFactorChallengeException')
            ->exception($send)
                ->isInstanceOf('Streamlike\Api\Exception\InvalidInputException')
                ->isNotInstanceOf('Streamlike\Api\Exception\InvalidTwoFactorChallengeException')
                ->hasMessage('METHOD_NOT_OFFERED')
            ->exception($send)
                ->isInstanceOf('Streamlike\Api\Exception\TooManyAttemptsException')
                ->string($this->exception->getApiMessage())
                    ->isIdenticalTo('TOO_MANY_CODES')
                ->integer($this->exception->getRetryAfter())
                    ->isIdenticalTo(540)
            ->exception($send)
                ->isInstanceOf('Streamlike\Api\Exception\TwoFactorCodeNotSentException')
                ->hasCode(502)
            ->exception($send)
                ->isInstanceOf('Streamlike\Api\Exception\ApiErrorException')
                ->hasCode(503)
                ->integer($this->exception->getRetryAfter())
                    ->isIdenticalTo(30)
            ->exception($verify)
                ->isInstanceOf('Streamlike\Api\Exception\InvalidTwoFactorChallengeException')
            ->exception($verify)
                ->isInstanceOf('Streamlike\Api\Exception\TooManyAttemptsException')
                ->integer($this->exception->getRetryAfter())
                    ->isIdenticalTo(1)
            ->variable($tested->getToken())
                ->isNull()
        ;
    }

    /**
     * Replaces the cURL transport of the SDK: each call takes the next response
     * of the list, given as [status, header lines, body].
     *
     * @return \ArrayObject the options of each request, in order
     */
    private function stubCurl(array $responses)
    {
        $requests = new \ArrayObject();
        $state = new \ArrayObject(['headerSize' => 0, 'status' => 0]);

        $this->function->curl_setopt_array = function ($ch, $options) use ($requests) {
            $requests[] = $options;

            return true;
        };
        $this->function->curl_exec = function ($ch) use (&$responses, $state) {
            list($status, $headers, $body) = array_shift($responses);
            $head = 'HTTP/1.1 '.$status."\r\n".implode("\r\n", $headers).(empty($headers) ? '' : "\r\n")."\r\n";
            $state['status'] = $status;
            $state['headerSize'] = strlen($head);

            return $head.$body;
        };
        $this->function->curl_getinfo = function ($ch, $option) use ($state) {
            return CURLINFO_HTTP_CODE === $option ? $state['status'] : $state['headerSize'];
        };

        return $requests;
    }

    /**
     * @dataProvider getArrayToFormData
     */
    public function testArrayToForm(array $input, array $expected)
    {
        $class = new \ReflectionClass('Streamlike\Api\Sdk');
        $method = $class->getMethod('arrayToForm');
        $method->setAccessible(true);

        $this
            ->array($method->invoke(null, $input))
                ->isIdenticalTo($expected)
        ;
    }

    public function getArrayToFormData()
    {
        return [
            [
                ['plop' => 'toto'],
                ['plop' => 'toto'],
            ],
            [
                ['plop' => ['toto']],
                ['plop[0]' => 'toto'],
            ],
            [
                ['plop' => [['plop' => 'toto']]],
                ['plop[0][plop]' => 'toto'],
            ],
            [
                ['toto' => [['toto1' => 'v1', 'toto2' => 'v2']]],
                ['toto[0][toto1]' => 'v1', 'toto[0][toto2]' => 'v2'],
            ],
            [
                ['toto' => [['toto1' => 'v1', 'toto2' => 'v2']], 'tata' => [['tata1' => 'a1', 'tata2' => 'v2']]],
                ['toto[0][toto1]' => 'v1', 'toto[0][toto2]' => 'v2', 'tata[0][tata1]' => 'a1', 'tata[0][tata2]' => 'v2'],
            ],
        ];
    }
}
