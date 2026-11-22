<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\SmartTable\Field\BaseField;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackCreatureTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackSectionTable;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackTable;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Порядок в паках — 0-based, как и в остальных модулях.
 */
final class BestiaryPackSortOrderTest extends TestCase
{
    /**
     * Первый элемент пака, секции и вхождения имеет sortOrder 0.
     *
     * @return void
     */
    public function testZeroSortOrderIsAllowed(): void
    {
        foreach ([BestiaryPackTable::class, BestiaryPackSectionTable::class, BestiaryPackCreatureTable::class] as $table) {
            $field = $this->field($table, 'sort_order');

            self::assertSame(0, $field->cast(0, true));
        }
    }

    /**
     * Возвращает поле карты по имени.
     *
     * @param class-string $table Класс карты.
     * @param string $name Имя поля.
     *
     * @return BaseField Поле.
     */
    private function field(string $table, string $name): BaseField
    {
        $defineFields = new ReflectionMethod($table, 'defineFields');
        foreach ($defineFields->invoke(new $table()) as $field) {
            self::assertInstanceOf(BaseField::class, $field);
            if ($field->name() === $name) {
                return $field;
            }
        }

        self::fail("Field {$name} is missing in {$table}");
    }
}
