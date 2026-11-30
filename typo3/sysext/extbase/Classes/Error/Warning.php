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

namespace TYPO3\CMS\Extbase\Error;

/**
 * An object representation of a generic warning. Subclass this to create
 * more specific warnings if necessary.
 *
 * @deprecated since v15, will be removed in v16
 */
class Warning extends Message
{
    /**
     * @var string
     */
    protected $message = 'Unknown warning';

    public function __construct(string $message, int $code, array $arguments = [], string $title = '')
    {
        trigger_error(
            'Class ' . self::class . ' is deprecated since TYPO3 v15.0 and will be removed in TYPO3 v16.0.'
            . ' TYPO3 Core never evaluates warnings or notices of a Result. Give feedback that'
            . ' must not fail validation directly, for example as a FlashMessage.',
            E_USER_DEPRECATED
        );
        parent::__construct($message, $code, $arguments, $title);
    }
}
