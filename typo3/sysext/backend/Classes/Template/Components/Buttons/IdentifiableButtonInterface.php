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

namespace TYPO3\CMS\Backend\Template\Components\Buttons;

/**
 * A button that can carry an identifier, which listeners of the
 * ModifyButtonBarEvent use to find, replace or remove it.
 *
 * Use IdentifiableButtonTrait to implement it.
 */
interface IdentifiableButtonInterface extends ButtonInterface
{
    public function getIdentifier(): string;

    public function setIdentifier(string $identifier): static;
}
