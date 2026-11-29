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

namespace TYPO3\CMS\FrontendLogin\EventListener;

use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Extbase\Event\Configuration\BeforeFlexFormConfigurationOverrideEvent;

/**
 * The mail templates and the sender of the password recovery mail are only
 * configured in TypoScript, never by FlexForm values of backend users.
 *
 * @internal
 */
final readonly class RemoveMailConfigurationFromFlexForm
{
    #[AsEventListener('felogin/remove-mail-configuration-from-flexform')]
    public function __invoke(BeforeFlexFormConfigurationOverrideEvent $event): void
    {
        $frameworkConfiguration = $event->getFrameworkConfiguration();
        if (($frameworkConfiguration['extensionName'] ?? '') !== 'Felogin'
            || ($frameworkConfiguration['pluginName'] ?? '') !== 'Login'
        ) {
            return;
        }
        $flexFormConfiguration = $event->getFlexFormConfiguration();
        if (!is_array($flexFormConfiguration['settings'] ?? null)) {
            return;
        }
        unset(
            $flexFormConfiguration['settings']['email'],
            $flexFormConfiguration['settings']['email_from'],
            $flexFormConfiguration['settings']['email_fromName']
        );
        $event->setFlexFormConfiguration($flexFormConfiguration);
    }
}
