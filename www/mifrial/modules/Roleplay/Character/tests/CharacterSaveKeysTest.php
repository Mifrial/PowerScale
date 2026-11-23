<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Tests;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Character\Service\Save\CharacterSaveKeys;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет белый список ключей сохранения.
 */
final class CharacterSaveKeysTest extends TestCase
{
    /**
     * Тип и слоты знания допустимы в строке способности.
     *
     * @return void
     */
    public function testKnowledgeKeysAreAllowed(): void
    {
        $keys = new CharacterSaveKeys();

        $keys->assertLists([
            [
                'ruleCode' => 'znanie',
                'level' => 2,
                'fieldCode' => 'physiology',
                'slots' => ['species' => ['code' => 'elf', 'text' => 'Эльфы']],
            ],
        ], [], [], []);

        self::assertTrue(true);
    }

    /**
     * Доли оплаты из дополнительного бюджета допустимы в строке способности.
     *
     * @return void
     */
    public function testCostSharesAreAllowed(): void
    {
        $keys = new CharacterSaveKeys();

        $keys->assertLists([
            [
                'ruleCode' => 'magic-resistance',
                'level' => 1,
                'costShares' => [
                    ['zoneCode' => 'os'],
                    ['zoneCode' => 'spirit', 'ruleCode' => 'fea'],
                ],
            ],
        ], [], [], []);

        self::assertTrue(true);
    }

    /**
     * Доля без зоны отклоняется.
     *
     * @return void
     */
    public function testCostShareWithoutZoneIsRejected(): void
    {
        $keys = new CharacterSaveKeys();

        $this->expectException(ActionException::class);
        $keys->assertLists([
            [
                'ruleCode' => 'magic-resistance',
                'level' => 1,
                'costShares' => [['ruleCode' => 'fea']],
            ],
        ], [], [], []);
    }

    /**
     * Неизвестный ключ строки способности отклоняется.
     *
     * @return void
     */
    public function testUnknownAbilityKeyIsRejected(): void
    {
        $keys = new CharacterSaveKeys();

        $this->expectException(ActionException::class);
        $keys->assertLists([['ruleCode' => 'znanie', 'level' => 1, 'unknown' => true]], [], [], []);
    }
}
