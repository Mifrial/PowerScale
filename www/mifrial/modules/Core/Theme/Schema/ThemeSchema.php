<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Schema;

use Mifrial\Core\SmartTable\Interface\Service\IOpenedSchema;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\Theme\Table\UserThemePageTable;
use Mifrial\Core\Theme\Table\UserThemePreferenceTable;
use Mifrial\Core\Theme\Table\UserThemeTable;

/**
 * Сверка карт Theme с физикой. Не порт соседа.
 */
final class ThemeSchema
{
    /**
     * Создаёт установщик схемы модуля.
     *
     * @param IOpenedSchema $themeSchema DDL `user_theme`.
     * @param IOpenedSchema $preferenceSchema DDL `user_theme_preference`.
     * @param IOpenedSchema $pageSchema DDL `user_theme_page`.
     *
     * @return void
     */
    public function __construct(
        private readonly IOpenedSchema $themeSchema,
        private readonly IOpenedSchema $preferenceSchema,
        private readonly IOpenedSchema $pageSchema,
    ) {
    }

    /**
     * Возвращает class-string карт модуля в порядке установки.
     *
     * @return array<int, class-string<SmartTableDefinition>> Карты Theme.
     */
    public static function getTableClasses(): array
    {
        return [
            UserThemeTable::class,
            UserThemePreferenceTable::class,
            UserThemePageTable::class,
        ];
    }

    /**
     * Приводит таблицы модуля к текущим картам.
     *
     * @return void
     */
    public function install(): void
    {
        $this->apply($this->themeSchema);
        $this->apply($this->preferenceSchema);
        $this->apply($this->pageSchema);
    }

    /**
     * Создаёт или обновляет одну карту.
     *
     * @param IOpenedSchema $openedSchema DDL одной таблицы.
     *
     * @return void
     */
    private function apply(IOpenedSchema $openedSchema): void
    {
        if ($openedSchema->exists()) {
            $openedSchema->updateTable();

            return;
        }

        $openedSchema->createTable();
    }
}
