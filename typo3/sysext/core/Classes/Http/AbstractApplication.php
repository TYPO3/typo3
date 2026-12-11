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

namespace TYPO3\CMS\Core\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Psr\Log\LoggerAwareTrait;
use TYPO3\CMS\Core\Core\ApplicationInterface;

/**
 * @internal
 */
abstract class AbstractApplication implements ApplicationInterface, RequestHandlerInterface, LoggerAwareInterface
{
    use LoggerAwareTrait;

    /**
     * @var RequestHandlerInterface|null
     */
    protected $requestHandler;

    /**
     * Outputs content
     */
    protected function sendResponse(ResponseInterface $response)
    {
        if ($response instanceof NullResponse) {
            return;
        }

        // @todo This requires some merge strategy or header callback handling
        if (!headers_sent()) {
            // If the response code was not changed by legacy code (still is 200)
            // then allow the PSR-7 response object to explicitly set it.
            // Otherwise let legacy code take precedence.
            // This code path can be deprecated once we expose the response object to third party code
            $statusLine = null;
            if (http_response_code() === 200) {
                $statusLine = 'HTTP/' . $response->getProtocolVersion() . ' ' . $response->getStatusCode() . ' ' . $response->getReasonPhrase();
                header($statusLine);
            }

            foreach ($response->getHeaders() as $name => $values) {
                // Allow replacement for first occurrence of header but afterward do not replace
                // to allow multiple headers to be sent. Set-Cookie is never replaced, to keep
                // cookies that have been set with setcookie() before.
                $replace = strtolower($name) !== 'set-cookie';
                foreach ($values as $value) {
                    header($name . ': ' . $value, $replace);
                    $replace = false;
                }
            }
            // PHP turns every response sending a WWW-Authenticate header into a 401,
            // which breaks e.g. "403 insufficient_scope" (RFC 6750) and "400 invalid_request"
            if ($statusLine !== null && $response->hasHeader('WWW-Authenticate')) {
                header($statusLine);
            }
        }
        $body = $response->getBody();
        if ($body instanceof SelfEmittableStreamInterface) {
            while (ob_get_level()) {
                ob_end_clean();
            }
            // Optimization for streams that use php functions like readfile() as fastpath for serving files.
            $body->emit();
        } else {
            echo $body->__toString();
        }
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $response = $this->requestHandler->handle($request);
        } catch (ImmediateResponseException $exception) {
            $response = $exception->getResponse();
        }
        return $response;
    }

    /**
     * Set up the application and shut it down afterwards
     */
    final public function run()
    {
        try {
            $request = ServerRequestFactory::fromGlobals();
        } catch (\InvalidArgumentException $e) {
            $this->logger?->debug('Rejected invalid request: {message}', [
                'message' => $e->getMessage(),
                'exception' => $e,
            ]);
            $this->sendResponse(new Response(null, 400));
            return;
        }

        $response = $this->handle($request);
        $this->sendResponse($response);
    }
}
