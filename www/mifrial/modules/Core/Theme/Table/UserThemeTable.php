<?php

declare(strict_types=1);

namespace Mifrial\Core\Theme\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\DateTimeField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;
use Mifrial\Core\SmartTable\Value\DateTimeNow;
use Mifrial\Core\Theme\Constant\ThemeLimits;
use Mifrial\Core\User\Field\UserReferenceField;

/**
 * Карта пользовательской темы `user_theme`.
 */
final class UserThemeTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'user_theme';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        $now = FieldSettings::fromOptions([
            'required' => true,
            'default' => DateTimeNow::instance(),
        ]);

        return [
            new IdField(),
            new UserReferenceField('user_id', FieldSettings::fromOptions(['required' => true]), 'cascade'),
            new StringField('title', FieldSettings::fromOptions(['required' => true]), ThemeLimits::TITLE_MAX_LENGTH),
            new JsonField('seeds', FieldSettings::fromOptions(['required' => true])),
            new DateTimeField('created_at', $now),
            new DateTimeField('updated_at', $now),
        ];
    }

    /**
     * Название уникально в аккаунте.
     *
     * @return array<int, array<int, string>> Кортежи unique.
     */
    protected function defineUniqueKeys(): array
    {
        return [['user_id', 'title']];
    }
}
