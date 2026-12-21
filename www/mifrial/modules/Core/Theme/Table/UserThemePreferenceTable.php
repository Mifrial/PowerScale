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
 * Карта настроек тем аккаунта `user_theme_preference`.
 */
final class UserThemePreferenceTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'user_theme_preference';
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
            new UserReferenceField(
                'user_id',
                FieldSettings::fromOptions(['required' => true, 'unique' => true]),
                'cascade',
            ),
            new StringField('default_theme_ref', FieldSettings::fromOptions([]), ThemeLimits::THEME_REF_MAX_LENGTH),
            new DateTimeField('updated_at', FieldSettings::fromOptions([
                'required' => true,
                'default' => DateTimeNow::instance(),
            ])),
        ];
    }
}
