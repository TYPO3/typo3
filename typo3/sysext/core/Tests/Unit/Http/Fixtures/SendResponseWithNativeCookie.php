<?php

declare(strict_types=1);

/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

/**
 * Router script for the PHP built-in web server, used by AbstractApplicationTest:
 * the CLI SAPI keeps no header list, so headers sent with header() and setcookie()
 * can only be observed in a response of a web SAPI.
 */

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Http\AbstractApplication;
use TYPO3\CMS\Core\Http\Response;

// This file must not be usable as an entry point if tests are deployed to a public web server.
$responseCookies = getenv('TYPO3_TEST_RESPONSE_COOKIES');
if (PHP_SAPI !== 'cli-server' || $responseCookies === false) {
    http_response_code(403);
    exit;
}

require __DIR__ . '/../../../../../../../vendor/autoload.php';

setcookie('native_cookie', '1', ['path' => '/']);

$response = new Response();
foreach (json_decode($responseCookies, true, 512, JSON_THROW_ON_ERROR) as $cookie) {
    $response = $response->withAddedHeader('Set-Cookie', $cookie);
}
$response->getBody()->write('ok');

(new class extends AbstractApplication {
    public function emit(ResponseInterface $response): void
    {
        $this->sendResponse($response);
    }
})->emit($response);
