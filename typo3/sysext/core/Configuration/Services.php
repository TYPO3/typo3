<?php

declare(strict_types=1);

namespace TYPO3\CMS\Core;

use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerAwareInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;
use TYPO3\CMS\Core\Attribute\AsAllowedCallable;
use TYPO3\CMS\Core\Attribute\AsAuthenticator;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Attribute\AsFileRenderer;
use TYPO3\CMS\Core\Attribute\AsFileStorageDriver;
use TYPO3\CMS\Core\Attribute\AsMetaTagManager;
use TYPO3\CMS\Core\Attribute\AsModuleAccessGate;
use TYPO3\CMS\Core\Attribute\AsRowUpdater;
use TYPO3\CMS\Core\Attribute\AsSecurityVoter;
use TYPO3\CMS\Core\Attribute\AsTextExtractor;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Imaging\IconProviderInterface;
use TYPO3\CMS\Core\Security\Authorization\Policy\AdminOnlyTableGrantInterface;
use TYPO3\CMS\Core\SystemResource\Publishing\FileSystem\FileSystemPublisherInterface;

return static function (ContainerConfigurator $container, ContainerBuilder $containerBuilder) {
    $containerBuilder->registerForAutoconfiguration(SingletonInterface::class)->addTag('typo3.singleton');
    $containerBuilder->registerForAutoconfiguration(LoggerAwareInterface::class)->addTag('psr.logger_aware');
    $containerBuilder->registerForAutoconfiguration(FileSystemPublisherInterface::class)->addTag('asset.filesystem_publisher');
    $containerBuilder->registerForAutoconfiguration(AdminOnlyTableGrantInterface::class)->addTag(AdminOnlyTableGrantInterface::TAG_NAME);

    // Services, to be read from container-aware dispatchers (on demand), therefore marked 'public'
    $containerBuilder->registerForAutoconfiguration(MiddlewareInterface::class)->addTag('typo3.middleware');
    $containerBuilder->registerForAutoconfiguration(RequestHandlerInterface::class)->addTag('typo3.request_handler');

    // Icon providers are resolved via the container by IconFactory (on demand), therefore marked 'public'
    $containerBuilder->registerForAutoconfiguration(IconProviderInterface::class)->addTag('icon.provider');

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsAuthenticator::class,
        static function (ChildDefinition $definition, AsAuthenticator $attribute): void {
            $definition->addTag(AsAuthenticator::TAG_NAME, ['realm' => $attribute->realm, 'priority' => $attribute->priority]);
        },
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsEventListener::class,
        static function (ChildDefinition $definition, AsEventListener $attribute, \Reflector $reflector): void {
            $definition->addTag(
                AsEventListener::TAG_NAME,
                [
                    'identifier' => $attribute->identifier,
                    'event' => $attribute->event,
                    'method' => $attribute->method ?? ($reflector instanceof \ReflectionMethod ? $reflector->getName() : null),
                    'before' => $attribute->before,
                    'after' => $attribute->after,
                ]
            );
        }
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsMessageHandler::class,
        static function (ChildDefinition $definition, AsMessageHandler $attribute, \Reflector $reflector): void {
            $definition->addTag(
                'messenger.message_handler',
                [
                    'bus' => $attribute->bus,
                    'fromTransport' => $attribute->fromTransport,
                    'handles' => $attribute->handles,
                    'method' => $attribute->method ?? ($reflector instanceof \ReflectionMethod ? $reflector->getName() : null),
                    'priority' => $attribute->priority,
                    'before' => $attribute->before,
                    'after' => $attribute->after,
                ]
            );
        }
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsCommand::class,
        static function (ChildDefinition $definition, AsCommand $attribute): void {
            $commands = explode('|', $attribute->name);
            $hidden = false;
            $name = array_shift($commands);

            if ($name === '') {
                // Symfony AsCommand attribute encodes hidden flag as an empty command name
                $hidden = true;
                $name = array_shift($commands);
            }

            if ($name === null) {
                // This happens in case no name and no aliases are given
                // @todo Throw exception
                return;
            }

            $definition->addTag(
                'console.command',
                [
                    'command' => $name,
                    'description' => $attribute->description,
                    'hidden' => $hidden,
                    // The `schedulable` flag is not configurable via symfony attribute parameters, use sane defaults.
                    // It can be overridden by using the Attribute #[AsNonSchedulableCommand] on a class.
                    'schedulable' => true,
                ]
            );

            foreach ($commands as $name) {
                $definition->addTag(
                    'console.command',
                    [
                        'command' => $name,
                        'hidden' => $hidden,
                        'alias' => true,
                    ]
                );
            }
        }
    );

    // notice: static method references cannot be analyzed this way, those are
    // resolved during runtime in `AllowedCallableAssertion` using reflection
    $containerBuilder->registerAttributeForAutoconfiguration(
        AsAllowedCallable::class,
        static function (ChildDefinition $definition, AsAllowedCallable $attribute, \Reflector $reflector): void {
            // @todo user functions are `'ClassName->methodName'`, class-based `__invoke()` is not supported yet
            if (!$reflector instanceof \ReflectionMethod) {
                return;
            }
            $definition->addTag(AsAllowedCallable::TAG_NAME, [
                'method' => $reflector->getName(),
            ]);
        }
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        UpgradeWizard::class,
        static function (ChildDefinition $definition, UpgradeWizard $attribute): void {
            $definition->addTag(UpgradeWizard::TAG_NAME, ['identifier' => $attribute->identifier]);
        },
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsFileRenderer::class,
        static function (ChildDefinition $definition, AsFileRenderer $attribute): void {
            $definition->addTag(AsFileRenderer::TAG_NAME, ['priority' => $attribute->priority]);
        },
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsFileStorageDriver::class,
        static function (ChildDefinition $definition, AsFileStorageDriver $attribute): void {
            $definition->addTag(AsFileStorageDriver::TAG_NAME, ['identifier' => $attribute->identifier]);
        },
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsTextExtractor::class,
        static function (ChildDefinition $definition, AsTextExtractor $attribute): void {
            $definition->addTag(AsTextExtractor::TAG_NAME, ['priority' => $attribute->priority]);
        },
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsSecurityVoter::class,
        static function (ChildDefinition $definition, AsSecurityVoter $attribute, \Reflector $reflector): void {
            if (!$reflector instanceof \ReflectionClass || !$reflector->implementsInterface(VoterInterface::class)) {
                throw new \LogicException(
                    sprintf('Security voter "%s" must implement "%s".', $definition->getClass(), VoterInterface::class),
                    1792768551
                );
            }
            $definition->addTag(AsSecurityVoter::TAG_NAME, ['priority' => $attribute->priority]);
        },
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsModuleAccessGate::class,
        static function (ChildDefinition $definition, AsModuleAccessGate $attribute): void {
            $definition->addTag(AsModuleAccessGate::TAG_NAME, [
                'identifier' => $attribute->identifier,
                'before' => implode(',', $attribute->before),
                'after' => implode(',', $attribute->after),
            ]);
        },
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsMetaTagManager::class,
        static function (ChildDefinition $definition, AsMetaTagManager $attribute): void {
            $definition->addTag(AsMetaTagManager::TAG_NAME, [
                'identifier' => $attribute->identifier,
                'before' => implode(',', $attribute->before),
                'after' => implode(',', $attribute->after),
            ]);
        },
    );

    $containerBuilder->registerAttributeForAutoconfiguration(
        AsRowUpdater::class,
        static function (ChildDefinition $definition, AsRowUpdater $attribute): void {
            $definition->addTag(AsRowUpdater::TAG_NAME, ['identifier' => $attribute->identifier ?: $definition->getClass()]);
        },
    );

    $containerBuilder->addCompilerPass(new DependencyInjection\SingletonPass('typo3.singleton'));
    $containerBuilder->addCompilerPass(new DependencyInjection\LoggerAwarePass('psr.logger_aware'));
    $containerBuilder->addCompilerPass(new DependencyInjection\LoggerInterfacePass());
    $containerBuilder->addCompilerPass(new DependencyInjection\MfaProviderPass('mfa.provider'));
    $containerBuilder->addCompilerPass(new DependencyInjection\FileRendererPass(AsFileRenderer::TAG_NAME));
    $containerBuilder->addCompilerPass(new DependencyInjection\TextExtractorPass(AsTextExtractor::TAG_NAME));
    $containerBuilder->addCompilerPass(new DependencyInjection\FileStorageDriverPass(AsFileStorageDriver::TAG_NAME));
    $containerBuilder->addCompilerPass(new DependencyInjection\AuthenticatorPass(AsAuthenticator::TAG_NAME));
    $containerBuilder->addCompilerPass(new DependencyInjection\MetaTagManagerPass(AsMetaTagManager::TAG_NAME));
    $containerBuilder->addCompilerPass(new DependencyInjection\SoftReferenceParserPass('softreference.parser'));
    $containerBuilder->addCompilerPass(new DependencyInjection\ListenerProviderPass('event.listener'));
    $containerBuilder->addCompilerPass(new DependencyInjection\PublicServicePass('typo3.middleware'));
    $containerBuilder->addCompilerPass(new DependencyInjection\PublicServicePass('typo3.request_handler'));
    $containerBuilder->addCompilerPass(new DependencyInjection\PublicServicePass('icon.provider'));
    $containerBuilder->addCompilerPass(new DependencyInjection\ConsoleCommandPass('console.command'));
    $containerBuilder->addCompilerPass(new DependencyInjection\MessageHandlerPass('messenger.message_handler'));
    $containerBuilder->addCompilerPass(new DependencyInjection\MessengerMiddlewarePass('messenger.middleware'));
    $containerBuilder->addCompilerPass(new DependencyInjection\AssetFileSystemPublisherPass('asset.filesystem_publisher'));
    $containerBuilder->addCompilerPass(new DependencyInjection\AllowedCallablePass(AsAllowedCallable::TAG_NAME));
    $containerBuilder->addCompilerPass(new DependencyInjection\AutowireInjectMethodsPass());
};
