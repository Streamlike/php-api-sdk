# Streamlike PHP API SDK

## Requirements

PHP needs to be a minimum version of PHP 5.4.0.

## Installation

Download package and include Sdk.php classe.

Or with composer:

`composer require streamlike/php-api-sdk`

## Samples

### Autoloading

```php
<?php

// via composer autoload
require './vendor/autoload.php';

// or basic require
require './src/Streamlike/Api/Sdk.php';
```

### Authentication - Get a session token

```php
<?php

$login = 'myStreamlikeLogin';
$password = 'myStreamlikePassword';

$sdk = new \Streamlike\Api\Sdk();
try {
    $result = $sdk->authenticate($login, $password);

    $sessionToken = $result['token'];

    var_dump($sessionToken);
} catch (\Exception $e) {
    if ($e instanceof Streamlike\Api\Exception\InvalidInputException) {
        print_r($e->getErrors());
    }
}
```

### Two-factor sign-in

When the company of the user has turned on two-factor authentication, the login and the
password alone give no token: `authenticate()` throws a `TwoFactorRequiredException`. It
carries a challenge to keep on your server (never in a page nor in a URL), and tells how the
user can prove the second factor:

| Getter | What it gives |
| --- | --- |
| `getChallenge()` | the challenge to send back with the code |
| `getMethods()` | the second factors of the user, among `totp` (authentication app), `email` and `sms` |
| `hasRecoveryCode()` | whether a recovery code is accepted in place of a code |
| `getExpiresIn()` | the lifetime of the challenge, in seconds |

`TwoFactorRequiredException` extends `AuthRequiredException`: code written before this
version still gets the exception it used to get on such an account.

Then:

- `sendTwoFactorCode($challenge, $method)` sends a code by `email` or by `sms`. Nothing to
  send for `totp` nor for a recovery code,
- `authenticateWithTwoFactor($challenge, $code)` takes the code received, the current code of
  the authentication app or a recovery code, and ends like `authenticate()`: same return
  value, and the SDK holds the session token.

```php
<?php

use Streamlike\Api\Exception\InvalidInputException;
use Streamlike\Api\Exception\InvalidTwoFactorChallengeException;
use Streamlike\Api\Exception\InvalidTwoFactorCodeException;
use Streamlike\Api\Exception\TooManyAttemptsException;
use Streamlike\Api\Exception\TwoFactorCodeNotSentException;
use Streamlike\Api\Exception\TwoFactorRequiredException;

session_start();
$sdk = new \Streamlike\Api\Sdk();

// Step 1: the login and the password
try {
    $result = $sdk->authenticate($login, $password);
    // no second factor for this user: $result['token'] is the session token
} catch (TwoFactorRequiredException $e) {
    // keep the challenge on the server side, and show the form of the code
    $_SESSION['sl_challenge'] = $e->getChallenge();
    $_SESSION['sl_challenge_expires_at'] = time() + $e->getExpiresIn();
    $_SESSION['sl_methods'] = $e->getMethods();           // e.g. ['totp', 'email', 'sms']
    $_SESSION['sl_recovery_code'] = $e->hasRecoveryCode();
} catch (InvalidInputException $e) {
    // wrong login or password
} catch (TooManyAttemptsException $e) {
    // too many failed attempts: wait for $e->getRetryAfter() seconds
}

// Step 2, on another request, when the user picks "email" or "sms"
try {
    $sdk->sendTwoFactorCode($_SESSION['sl_challenge'], 'email');
} catch (InvalidTwoFactorChallengeException $e) {
    // the challenge is expired or used: back to step 1
} catch (InvalidInputException $e) {
    // 'METHOD_NOT_OFFERED' === $e->getMessage(): not one of getMethods()
} catch (TooManyAttemptsException $e) {
    // too many codes sent or tried: wait for $e->getRetryAfter() seconds
} catch (TwoFactorCodeNotSentException $e) {
    // the e-mail or the SMS could not be sent: send again, or offer another method
}

// Step 3: the code typed by the user (received, read in the authentication app, or a recovery code)
try {
    $result = $sdk->authenticateWithTwoFactor($_SESSION['sl_challenge'], $code);
    unset($_SESSION['sl_challenge']);

    $sessionToken = $result['token'];
} catch (InvalidTwoFactorCodeException $e) {
    // wrong code: the challenge still stands, the user may try again
} catch (InvalidTwoFactorChallengeException $e) {
    // the challenge is expired or used: back to step 1
} catch (TooManyAttemptsException $e) {
    // too many wrong codes: wait for $e->getRetryAfter() seconds
}
```

Catch `InvalidTwoFactorCodeException` and `InvalidTwoFactorChallengeException` before
`InvalidInputException`, which they extend.

### Errors

| HTTP status | Exception | What it carries |
| --- | --- | --- |
| 400 | `InvalidInputException` | `getMessage()`: the message of the API, `getErrors()`: its error list |
| 400, wrong second factor code | `InvalidTwoFactorCodeException` (extends `InvalidInputException`) | same |
| 400, dead second factor challenge | `InvalidTwoFactorChallengeException` (extends `InvalidInputException`) | same |
| 401, 403 | `AuthRequiredException` | `getCode()`: the status |
| 403 `TWO_FACTOR_REQUIRED` | `TwoFactorRequiredException` (extends `AuthRequiredException`) | the challenge, see above |
| 429 | `TooManyAttemptsException` (extends `ApiErrorException`) | `getApiMessage()`, `getRetryAfter()` |
| 502 `CODE_NOT_SENT` | `TwoFactorCodeNotSentException` (extends `ApiErrorException`) | `getApiMessage()` |
| any other 4xx or 5xx | `ApiErrorException` | `getApiMessage()`, `getData()`, `getRetryAfter()` |

All of them extend `Streamlike\Api\Exception\Exception`. On an `ApiErrorException`,
`getMessage()` is `Invalid request` (4xx) or `Server error` (5xx), `getCode()` is the HTTP
status, `getApiMessage()` is the message of the API (`TOO_MANY_ATTEMPTS`, `TOO_MANY_CODES`,
`SERVICE_UNAVAILABLE`...) and `getRetryAfter()` the `Retry-After` header in seconds, `null`
when the API gave none.

### GET medias list

```php
<?php

$sdk = new \Streamlike\Api\Sdk($sessionToken);
try {
    $result = $sdk->call('medias');

    var_dump($result);
} catch (\Exception $e) {
    // handle errors
}

```

### POST a new media

```php
<?php

$sdk = new \Streamlike\Api\Sdk($sessionToken);
try {
    $data = [
        'name' => 'via sdk',
        'permalink' => 'via-sdk',
        'type' => 'video',
        'visibility' => [
            'state' => 'online',
        ],
    ];

    $files = [
        'source' => [
            'encode' => [
                'media_file' => '/path/to/video/file',
            ],
        ],
    ];

    $result = $sdk->call('medias', 'POST', $data, $files);
} catch (\Exception $e) {
    if ($e instanceof Streamlike\Api\Exception\InvalidInputException) {
        print_r($e->getErrors());
    }
}
```

## Running tests

Do a `git clone` on the Github repository:

```
git clone git@github.com:Streamlike/php-api-sdk.git streamlike-api
cd streamlike-api
```

Install dependencies using composer:

```
composer install
```

Run tests:

```
php vendor/bin/atoum -d tests
```
