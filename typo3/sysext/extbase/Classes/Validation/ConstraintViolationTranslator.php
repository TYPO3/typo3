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

namespace TYPO3\CMS\Extbase\Validation;

use Symfony\Component\DependencyInjection\Attribute\Autoconfigure;
use Symfony\Component\Translation\Loader\XliffFileLoader;
use Symfony\Component\Translation\Translator;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Validation;
use TYPO3\CMS\Core\Localization\Locale;

/**
 * Translates the message of a Symfony constraint violation with the
 * translation catalogs shipped by symfony/validator.
 *
 * @internal only to be used within Extbase, not part of TYPO3 Core API.
 */
#[Autoconfigure(public: true)]
final readonly class ConstraintViolationTranslator
{
    private Translator $translator;

    public function __construct()
    {
        $this->translator = new Translator('en');
        $this->translator->setFallbackLocales(['en']);
        $this->translator->addLoader('xlf', new XliffFileLoader());

        $directory = dirname(new \ReflectionClass(Validation::class)->getFileName()) . '/Resources/translations';
        foreach (glob($directory . '/validators.*.xlf') ?: [] as $file) {
            $symfonyLocale = substr(basename($file, '.xlf'), strlen('validators.'));
            $this->translator->addResource('xlf', $file, $symfonyLocale, 'validators');
        }
    }

    public function translate(ConstraintViolationInterface $violation, Locale $locale): string
    {
        $parameters = $violation->getParameters();
        if ($violation->getPlural() !== null) {
            $parameters = ['%count%' => $violation->getPlural()] + $parameters;
        }

        $symfonyLocale = $locale->getName() === 'default' ? 'en' : str_replace('-', '_', $locale->getName());

        return $this->translator->trans($violation->getMessageTemplate(), $parameters, 'validators', $symfonyLocale);
    }
}
