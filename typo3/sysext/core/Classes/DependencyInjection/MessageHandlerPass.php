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

namespace TYPO3\CMS\Core\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\RuntimeException;
use TYPO3\CMS\Core\Messenger\HandlersLocatorFactory;
use TYPO3\CMS\Core\Service\DependencyOrderingService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @internal
 */
final class MessageHandlerPass implements CompilerPassInterface
{
    private ContainerBuilder $container;

    private readonly DependencyOrderingService $orderer;

    public function __construct(private readonly string $tagName)
    {
        $this->orderer = new DependencyOrderingService();
    }

    public function process(ContainerBuilder $container): void
    {
        $this->container = $container;

        if (!$container->hasDefinition(HandlersLocatorFactory::class)) {
            // If there's no listener provider registered to begin with, don't bother registering listeners with it.
            return;
        }

        $handlersLocatorFactory = $container->findDefinition(HandlersLocatorFactory::class);

        foreach ($this->collectHandlers($container) as $message => $handlers) {
            foreach ($this->orderer->orderByDependencies($this->resolveOrderingReferences($handlers)) as $handler) {
                $handlersLocatorFactory->addMethodCall('addHandler', [
                    $message,
                    $handler['service'],
                    $handler['method'] ?? '__invoke',
                    $handler['fromTransport'] ?? null,
                ]);
            }
        }
    }

    /**
     * Collects all handlers from the container.
     */
    private function collectHandlers(ContainerBuilder $container): array
    {
        $unorderedHandlers = [];
        foreach ($container->findTaggedServiceIds($this->tagName) as $serviceName => $tags) {
            $service = $container->findDefinition($serviceName);
            $service->setPublic(true);
            foreach ($tags as $attributes) {
                $messageHandlers = $attributes['message'] ?? $this->getParameterType($serviceName, $service, $attributes['method'] ?? '__invoke');
                if ($messageHandlers === null || $messageHandlers === '' || $messageHandlers === []) {
                    throw new \InvalidArgumentException(
                        'Service tag "messenger.message_handler" requires a message attribute to be defined or the method must declare a parameter type.  Missing in: ' . $serviceName,
                        1606732015
                    );
                }
                if (is_string($messageHandlers)) {
                    $messageHandlers = [$messageHandlers];
                }
                // A from_transport binding may be a single transport name, a list
                // of transport names or null/unset (all transports). The repeatable
                // AsMessageHandler attribute additionally yields one tag per
                // occurrence, so several bindings for the same handler are merged
                // below via the transport-aware identifier.
                $fromTransports = HandlersLocatorFactory::normalizeTransports($attributes['fromTransport'] ?? null);
                sort($fromTransports);
                foreach ($messageHandlers as $messageHandler) {
                    // Include the receiving transports in the identifier so a service
                    // that registers the same message+method for different transports
                    // is not collapsed to a single handler, while an identical binding
                    // (e.g. a duplicate attribute) still de-duplicates.
                    $messageIdentifier = sprintf('%s->%s@%s', $serviceName, $attributes['method'] ?? '__invoke', implode(',', $fromTransports));
                    $unorderedHandlers[$messageHandler][$messageIdentifier] = [
                        'service' => $serviceName,
                        'class' => $service->getClass(),
                        'method' => $attributes['method'] ?? null,
                        'fromTransport' => $fromTransports === [] ? null : $fromTransports,
                        'before' => $this->normalizeOrderingReferences($attributes['before'] ?? null),
                        'after' => $this->normalizeOrderingReferences($attributes['after'] ?? null),
                    ];
                }
            }
        }
        return $unorderedHandlers;
    }

    /**
     * @param string|string[]|null $references A comma-separated string from a service tag or a list from AsMessageHandler
     * @return string[]
     */
    private function normalizeOrderingReferences(string|array|null $references): array
    {
        if (is_array($references)) {
            return array_values(array_filter(array_map(trim(...), $references), static fn(string $reference): bool => $reference !== ''));
        }
        return GeneralUtility::trimExplode(',', (string)$references, true);
    }

    /**
     * Handlers are identified by "service->method@transports" internally, while
     * "before" and "after" reference them by service id, class name or
     * "service::method". Each reference is replaced by the identifiers of the
     * handlers of the same message it matches.
     */
    private function resolveOrderingReferences(array $handlers): array
    {
        foreach ($handlers as $identifier => $handler) {
            foreach (['before', 'after'] as $key) {
                $resolved = [];
                foreach ($handler[$key] as $reference) {
                    $matches = $this->findHandlersByReference($handlers, $reference);
                    unset($matches[$identifier]);
                    array_push($resolved, ...($matches === [] ? [$reference] : array_keys($matches)));
                }
                $handlers[$identifier][$key] = array_values(array_unique($resolved));
            }
        }
        return $handlers;
    }

    private function findHandlersByReference(array $handlers, string $reference): array
    {
        [$serviceOrClass, $method] = str_contains($reference, '::') ? explode('::', $reference, 2) : [$reference, null];
        $serviceOrClass = ltrim($serviceOrClass, '\\');
        return array_filter(
            $handlers,
            static fn(array $handler): bool => ($handler['service'] === $serviceOrClass || $handler['class'] === $serviceOrClass)
                && ($method === null || ($handler['method'] ?? '__invoke') === $method)
        );
    }

    /**
     * Derives the class type(s) of the first argument of a given method.
     * Supporting union types, this method returns the class type(s) as list.
     *
     * @return string[]|null A list of class types or NULL on failure
     */
    private function getParameterType(string $serviceName, Definition $definition, string $method = '__invoke'): ?array
    {
        // A Reflection exception should never actually get thrown here, but linters want a try-catch just in case.
        try {
            if (!$definition->isAutowired()) {
                throw new \InvalidArgumentException(
                    sprintf('Service "%s" has message handlers defined but does not declare a message to handle to and is not configured to autowire it from the handle method. Set autowire: true to enable auto-detection of the handled message.', $serviceName),
                    1606732016,
                );
            }
            $params = $this->getReflectionMethod($serviceName, $definition, $method)->getParameters();
            $rType = count($params) ? $params[0]->getType() : null;
            if ($rType instanceof \ReflectionNamedType) {
                return [$rType->getName()];
            }
            if ($rType instanceof \ReflectionUnionType) {
                $types = [];
                foreach ($rType->getTypes() as $type) {
                    if ($type instanceof \ReflectionNamedType) {
                        $types[] = $type->getName();
                    }
                }
                if ($types === []) {
                    throw new \InvalidArgumentException(
                        sprintf('Service "%s" registers method "%s" as a message handler, but does not specify a message type and the method\'s first parameter does not contain a valid class type. Declare a valid class type for the method parameter or specify a message class explicitly', $serviceName, $method),
                        1606732017,
                    );
                }
                return $types;
            }
            throw new \InvalidArgumentException(
                sprintf('Service "%s" registers method "%s" as a message handler, but does not specify a message type and the method does not type a parameter. Declare a class type for the method parameter or specify a event message explicitly', $serviceName, $method),
                1606732022,
            );
        } catch (\ReflectionException $e) {
            // The collectHandlers() method will convert this to an exception.
            return null;
        }
    }

    /**
     * @throws RuntimeException
     * This method borrowed very closely from Symfony's AbstractRecursivePass (and the ListenerProviderPass).
     * @see \TYPO3\CMS\Core\DependencyInjection\ListenerProviderPass::getReflectionMethod()
     */
    private function getReflectionMethod(string $serviceName, Definition $definition, string $method): \ReflectionFunctionAbstract
    {
        if (!$class = $definition->getClass()) {
            throw new RuntimeException(sprintf('Invalid service "%s": the class is not set.', $serviceName), 1606732018);
        }

        if (!$r = $this->container->getReflectionClass($class)) {
            throw new RuntimeException(sprintf('Invalid service "%s": class "%s" does not exist.', $serviceName, $class), 1606732019);
        }

        if (!$r->hasMethod($method)) {
            throw new RuntimeException(sprintf('Invalid service "%s": method "%s()" does not exist.', $serviceName, $class !== $serviceName ? $class . '::' . $method : $method), 1606732020);
        }

        $r = $r->getMethod($method);
        if (!$r->isPublic()) {
            throw new RuntimeException(sprintf('Invalid service "%s": method "%s()" must be public.', $serviceName, $class !== $serviceName ? $class . '::' . $method : $method), 1606732021);
        }

        return $r;
    }
}
