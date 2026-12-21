<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;
use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\User\Field\UserReferenceField;

/**
 * Карта назначений тем страницам `user_theme_page`.
 */
final class UserThemePageTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'user_theme_page';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        return [
            new IdField(),
            new UserReferenceField('user_id', FieldSettings::fromOptions(['required' => true]), 'cascade'),
            new StringField(
                'page_key',
                FieldSettings::fromOptions(['required' => true, 'collation' => 'utf8mb4_bin']),
                ThemeLimits::PAGE_KEY_MAX_LENGTH,
            ),
            new StringField(
                'theme_ref',
                FieldSettings::fromOptions(['required' => true]),
                ThemeLimits::THEME_REF_MAX_LENGTH,
            ),
            new DateTimeField('updated_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
        ];
    }

    /**
     * Страница уникальна в аккаунте.
     *
     * @return array<int, array<int, string>> Кортежи unique.
     */
    protected function defineUniqueKeys(): array
    {
        return [['user_id', 'page_key']];
    }
}
