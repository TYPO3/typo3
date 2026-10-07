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

namespace TYPO3\CMS\Backend\Tests\Functional\Form\Container;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\Form\Container\InlineRecordContainer;
use TYPO3\CMS\Backend\Form\FormDataCompiler;
use TYPO3\CMS\Backend\Form\FormDataGroup\TcaDatabaseRecord;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Schema\TcaSchemaFactory;
use TYPO3\CMS\Core\Type\Bitmask\Permission;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class InlineRecordContainerTest extends FunctionalTestCase
{
    private const string DELETE_CONTROL_MARKER = 't3js-editform-delete-inline-record';
    private const string PARENT_TABLE = 'tx_testinlinedefaultasreadonly_parent';
    private const string CHILD_TABLE = 'tx_testinlinedefaultasreadonly_child';

    protected array $testExtensionsToLoad = [
        'typo3/sysext/backend/Tests/Functional/Fixtures/Extensions/test_inline_default_as_readonly',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/InlineRecordContainer.csv');
        $backendUser = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
    }

    #[Test]
    public function deleteControlIsRenderedForEditorWithContentEditPermissionOnParentPage(): void
    {
        $child = $this->compileChild();

        self::assertSame(Permission::ALL, $child['userPermissionOnPage']);
        self::assertStringContainsString(self::DELETE_CONTROL_MARKER, $this->renderChild($child));
    }

    /**
     * The container relies on the permissions the form data providers determined for
     * the child record and must not calculate them on its own again.
     */
    #[Test]
    public function deleteControlIsNotRenderedWithoutContentEditPermissionInFormData(): void
    {
        $child = $this->compileChild();
        $child['userPermissionOnPage'] = Permission::PAGE_SHOW;

        self::assertStringNotContainsString(self::DELETE_CONTROL_MARKER, $this->renderChild($child));
    }

    /**
     * Children on the root level of a table which ignores the root level restriction
     * get all controls for editors, as DatabaseUserPermissionCheck and DataHandler
     * grant full access to these records.
     */
    #[Test]
    public function deleteControlIsRenderedForEditorOnRootLevelChildOfTableIgnoringRootLevelRestriction(): void
    {
        foreach ([self::PARENT_TABLE, self::CHILD_TABLE] as $table) {
            $GLOBALS['TCA'][$table]['ctrl']['rootLevel'] = -1;
            $GLOBALS['TCA'][$table]['ctrl']['security']['ignoreRootLevelRestriction'] = true;
        }
        $this->get(TcaSchemaFactory::class)->rebuild($GLOBALS['TCA']);

        $child = $this->compileChild(2);

        self::assertSame(0, $child['effectivePid']);
        self::assertSame(Permission::ALL, $child['userPermissionOnPage']);
        self::assertStringContainsString(self::DELETE_CONTROL_MARKER, $this->renderChild($child));
    }

    #[Test]
    public function collapseToggleHasNoHiddenPrefixWithoutAHiddenField(): void
    {
        self::assertStringNotContainsString(
            't3js-hidden-record-prefix',
            $this->renderChild($this->compileChild()),
        );
    }

    #[Test]
    public function hiddenRecordPrefixesTheCollapseToggleAccessibleName(): void
    {
        $html = $this->renderChild($this->hiddenChild(1));

        self::assertStringContainsString('panel-hidden', $html);
        self::assertMatchesRegularExpression(
            '#<button class="panel-button collapsed"[^>]*>\s*<span class="visually-hidden t3js-hidden-record-prefix">Hidden: </span>#',
            $html,
        );
    }

    #[Test]
    public function visibleRecordHasNoHiddenPrefixOnTheCollapseToggle(): void
    {
        $html = $this->renderChild($this->hiddenChild(0));

        self::assertStringNotContainsString('panel-hidden', $html);
        self::assertStringNotContainsString('t3js-hidden-record-prefix', $html);
    }

    #[Test]
    public function recordTitleZeroIsRenderedInHeader(): void
    {
        $child = $this->compileChild();
        $child['recordTitle'] = '0';

        self::assertMatchesRegularExpression('#<div class="panel-title"><span id="[^"]*_label">0</span></div>#', $this->renderChild($child));
    }

    /**
     * @return array<string, mixed>
     */
    private function hiddenChild(int $hidden): array
    {
        $child = $this->compileChild();
        $child['processedTca']['ctrl']['enablecolumns']['disabled'] = 'hidden';
        $child['databaseRow']['hidden'] = $hidden;
        return $child;
    }

    /**
     * @return array<string, mixed>
     */
    private function compileChild(int $parentUid = 1): array
    {
        $formData = $this->get(FormDataCompiler::class)->compile(
            [
                'vanillaUid' => $parentUid,
                'request' => $this->createRequest(),
                'command' => 'edit',
                'tableName' => self::PARENT_TABLE,
            ],
            $this->get(TcaDatabaseRecord::class),
        );
        $parentColumn = $formData['processedTca']['columns']['children'];
        $child = $parentColumn['children'][0];
        $child['request'] = $this->createRequest();
        $child['inlineParentUid'] = $parentUid;
        $child['inlineFirstPid'] = $formData['inlineFirstPid'];
        $child['inlineParentConfig'] = $parentColumn['config'] + ['inline' => ['first' => 1, 'last' => 1]];
        $child['inlineData'] = [];
        $child['inlineStructure'] = [
            'stable' => [
                [
                    'table' => self::PARENT_TABLE,
                    'uid' => $parentUid,
                    'field' => 'children',
                    'config' => $parentColumn['config'],
                ],
            ],
        ];
        $child['isInlineChildExpanded'] = false;
        return $child;
    }

    /**
     * @param array<string, mixed> $child
     */
    private function renderChild(array $child): string
    {
        $subject = $this->get(InlineRecordContainer::class);
        $subject->setData($child);
        return $subject->render()['html'];
    }

    private function createRequest(): ServerRequest
    {
        return new ServerRequest()
            ->withAttribute('route', new Route('', []))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE);
    }
}
