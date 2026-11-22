<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\SmartTable\Field\BaseField;
use Mifrial\Core\SmartTable\Field\IntField;
use Mifrial\Core\SmartTable\Field\JsonField;
use Mifrial\Core\SmartTable\Field\ReferenceField;
use Mifrial\Core\User\Field\UserReferenceField;
use Mifrial\Roleplay\Bestiary\Table\BestiaryCreatureTable;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Карта bestiary_creature: только lineage-связь, без FK на Game.
 */
final class BestiaryCreatureTableTest extends TestCase
{
    /**
     * Игровая область и lineage — обычные nullable int, а не ссылки.
     *
     * @return void
     */
    public function testNoForeignKeyToGame(): void
    {
        $fields = $this->fields();

        self::assertInstanceOf(IntField::class, $fields['game_id']);
        self::assertNotInstanceOf(ReferenceField::class, $fields['game_id']);
        self::assertFalse($fields['game_id']->settings()->required());
        self::assertInstanceOf(IntField::class, $fields['source_creature_id']);
        self::assertNotInstanceOf(ReferenceField::class, $fields['source_creature_id']);
        self::assertFalse($fields['source_creature_id']->settings()->required());
    }

    /**
     * Владелец — nullable пользовательская ссылка, лист и CAS обязательны.
     *
     * @return void
     */
    public function testOwnerAndVersion(): void
    {
        $fields = $this->fields();

        self::assertInstanceOf(UserReferenceField::class, $fields['owner_id']);
        self::assertFalse($fields['owner_id']->settings()->required());
        self::assertSame('setNull', $fields['owner_id']->onDelete());
        self::assertInstanceOf(JsonField::class, $fields['version']);
        self::assertTrue($fields['version']->settings()->required());
        self::assertInstanceOf(IntField::class, $fields['actual_version']);
        self::assertSame(1, $fields['actual_version']->settings()->defaultValue());
    }

    /**
     * Возвращает поля карты по именам.
     *
     * @return array<string, BaseField> Поля.
     */
    private function fields(): array
    {
        $defineFields = new ReflectionMethod(BestiaryCreatureTable::class, 'defineFields');
        $fields = [];
        foreach ($defineFields->invoke(new BestiaryCreatureTable()) as $field) {
            self::assertInstanceOf(BaseField::class, $field);
            $fields[$field->name()] = $field;
        }

        return $fields;
    }
}
