<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Tests;

use Mifrial\Core\Theme\Schema\ThemeSchema;
use Mifrial\Core\Theme\Setup\ThemeModuleSetup;
use Mifrial\Core\Theme\Table\UserThemePageTable;
use Mifrial\Core\Theme\Table\UserThemePreferenceTable;
use Mifrial\Core\Theme\Table\UserThemeTable;
use PHPUnit\Framework\TestCase;

final class ThemeModuleSetupTest extends TestCase
{
    /**
     * Порядок карт установки: тема, настройки, страницы.
     *
     * @return void
     */
    public function testSchemaTableClassesOrder(): void
    {
        self::assertSame([
            UserThemeTable::class,
            UserThemePreferenceTable::class,
            UserThemePageTable::class,
        ], ThemeSchema::getTableClasses());
    }

    /**
     * Setup отдаёт те же карты и пустые data-шаги.
     *
     * @return void
     */
    public function testModuleSetupMatchesSchema(): void
    {
        $moduleSetup = new ThemeModuleSetup();

        self::assertSame(ThemeSchema::getTableClasses(), $moduleSetup->getTableClasses());
        self::assertSame([], $moduleSetup->getDataSteps());
    }
}
