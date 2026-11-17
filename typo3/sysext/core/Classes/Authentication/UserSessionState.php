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

namespace TYPO3\CMS\Core\Authentication;

/**
 * The state of the user session of a request, see UserSessionResolver.
 *
 * @internal not part of TYPO3 Core API yet, still experimental as part of the
 *           authentication pipeline groundwork
 */
enum UserSessionState
{
    /**
     * The session is not bound to a user.
     */
    case Anonymous;
    /**
     * The session of a user has expired, the user has been logged off.
     */
    case Expired;
    /**
     * The user the session is bound to cannot be found (anymore), e.g.
     * because the user has been disabled or deleted.
     */
    case UserNotFound;
    case Active;
}
