<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Tests;

use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Core\SmartTable\Service\Query\RowAssembler;
use Mifrial\Roleplay\Bestiary\Dto\BestiarySectionValues;
use Mifrial\Roleplay\Bestiary\Table\BestiaryPackSectionTable;
use PHPUnit\Framework\TestCase;

/**
 * Строка раздела пака обязана проходить сборку SmartTable без БД.
 */
final class BestiarySectionValuesTest extends TestCase
{
    /**
     * Дата ядра, а не нативный DateTime: иначе updated_at отвергается полем.
     *
     * @return void
     */
    public function testSectionRowIsAcceptedBySmartTable(): void
    {
        $values = BestiarySectionValues::fromInput([
            'code' => 'wars',
            'name' => 'Войны',
            'description' => '',
            'parentCode' => null,
            'sortOrder' => 0,
            'icon' => 'mdi-sword',
        ]);

        $row = $values->toRow(1, DateTime::now());
        $payload = (new RowAssembler())->assembleInsert($row, new BestiaryPackSectionTable());

        self::assertSame('wars', $payload['code']);
        self::assertNull($payload['parent_code']);
        self::assertIsInt($payload['updated_at']);
        self::assertSame(0, $payload['sort_order']);
    }
}
