<?php

declare(strict_types=1);

use TYPO3\CMS\Extbase\Tests\Unit\Persistence\Fixture\Domain\Model\A;

$classes = 'overwritten';
$activePackage = null;

return [
    A::class => [
        'tableName' => 'tx_overwriting',
    ],
];
