<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Map\Table;

use Mifrial\Core\SmartTable\Dto\FieldSettings;
use Mifrial\Core\SmartTable\Field\BoolField;
use Mifrial\Core\SmartTable\Field\IdField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\SmartTable\Field\StringField;
use Mifrial\Core\SmartTable\Table\SmartTableDefinition;

/**
 * Карта `map_symbol`: штамп на карте — город, дерево, камень, гора.
 */
final class MapSymbolTable extends SmartTableDefinition
{
    /**
     * Задаёт физическое имя таблицы.
     *
     * @return string Имя.
     */
    protected function tableName(): string
    {
        return 'map_symbol';
    }

    /**
     * Перечисляет поля определения.
     *
     * @return array Список полей.
     */
    protected function defineFields(): array
    {
        return [
            ...$this->keyFields(),
            ...$this->placementFields(),
            ...$this->viewFields(),
        ];
    }

    /**
     * Ключи штампа: карта.
     *
     * @return array Список полей.
     */
    private function keyFields(): array
    {
        return [
            new IdField(),
            new ReferenceField(
                'map_id',
                FieldSettings::fromOptions(['required' => true, 'indexed' => true]),
                MapTable::class,
                'cascade',
            ),
            // Ссылка на `asset_item` без FK: карта не тянет схему библиотеки,
            // а существование и коллекцию проверяет валидатор сохранения.
            new IntField('asset_id', FieldSettings::fromOptions(['required' => true]), 1),
            // Поселение-штамп связано с узлом явно: узел хранит имя, ссылку и
            // описание, штамп — только внешний вид. Каскад удаляет картинку
            // вместе с местом.
            new ReferenceField(
                'node_id',
                FieldSettings::fromOptions(['indexed' => true]),
                MapNodeTable::class,
                'cascade',
            ),
        ];
    }

    /**
     * Место и поворот штампа в мировых координатах.
     *
     * @return array Список полей.
     */
    private function placementFields(): array
    {
        return [
            new IntField('x', FieldSettings::fromOptions(['required' => true]), 0),
            new IntField('y', FieldSettings::fromOptions(['required' => true]), 0),
            new IntField('scale', FieldSettings::fromOptions([
                'required' => true,
                'default' => 100,
            ]), 10, 800),
            new IntField('rotation', FieldSettings::fromOptions([
                'required' => true,
                'default' => 0,
            ]), 0, 359),
            new StringField('mirror', FieldSettings::fromOptions([
                'required' => true,
                'default' => 'none',
            ]), 8),
            // Непроходимый контур штампа в локальных координатах (от основания).
            // Хранится отдельно от областей: принадлежит штампу и масштабируется
            // вместе с ним. В просмотре не рисуется.
            new JsonField('footprint', FieldSettings::fromOptions([])),
            // Ручки Безье по вершинам контура: кривая разворачивается в полигон
            // при отрисовке. Пусто — рёбра прямые, как у старых контуров.
            new JsonField('footprint_handles', FieldSettings::fromOptions([])),
            // Передний план горы в тех же локальных координатах: деревья внутри
            // рисуются поверх скалы. У остальных штампов пусто.
            new JsonField('front', FieldSettings::fromOptions([])),
            // Ручки Безье переднего плана.
            new JsonField('front_handles', FieldSettings::fromOptions([])),
            // Контур утоптанной земли: площадка грунта не обязана совпадать с
            // силуэтом. Пусто — площадка берёт контур основания.
            new JsonField('trampled_footprint', FieldSettings::fromOptions([])),
            // Ручки Безье контура утоптанной земли.
            new JsonField('trampled_handles', FieldSettings::fromOptions([])),
            // Контур тени: нарисованная от руки тень стен и башен. Тень есть
            // только у штампа с контуром.
            new JsonField('shadow_footprint', FieldSettings::fromOptions([])),
            // Ручки Безье контура тени.
            new JsonField('shadow_handles', FieldSettings::fromOptions([])),
            // Утоптанная земля вокруг штампа: площадка грунта по контуру.
            new BoolField('trampled', FieldSettings::fromOptions([
                'required' => true,
                'default' => false,
            ])),
        ];
    }

    /**
     * Порядок отрисовки среди штампов.
     *
     * @return array Список полей.
     */
    private function viewFields(): array
    {
        return [
            new IntField('sort_order', FieldSettings::fromOptions([
                'required' => true,
                'default' => 0,
            ]), 0, null),
        ];
    }
}
