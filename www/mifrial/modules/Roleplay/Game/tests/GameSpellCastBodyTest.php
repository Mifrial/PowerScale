<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Core\Kernel\Exception\ActionException;
use Mifrial\Roleplay\Game\Dto\Action\CastGameSpellInput;
use Mifrial\Roleplay\Game\Service\GameSpellCastBody;
use PHPUnit\Framework\TestCase;

/**
 * Проверяет разбор тела game.castSpell.
 */
final class GameSpellCastBodyTest extends TestCase
{
    /**
     * Корректный запрос нормализуется.
     *
     * @return void
     */
    public function testNormalizesValidBody(): void
    {
        $body = (new GameSpellCastBody())->parse($this->input());

        self::assertSame(['type' => 'character', 'id' => 3], $body['actor']);
        self::assertSame(['type' => 'npc', 'id' => 7], $body['target']);
        self::assertSame(['x' => ['base' => 4, 'size' => 0], 'bonus' => 2], $body['parameters']);
        self::assertSame(
            [
                'source' => ['kind' => 'item', 'inventoryId' => 9],
                'value' => ['base' => 3, 'size' => 0],
            ],
            $body['usedPower'],
        );
        self::assertSame(1, $body['distanceIpari']);
        self::assertSame(2, $body['expectedTargetVersion']);
    }

    /**
     * Список вместо карты параметров отклоняется.
     *
     * @return void
     */
    public function testRejectsListParameters(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(parameters: [4]));
    }

    /**
     * Цель без версии листа отклоняется.
     *
     * @return void
     */
    public function testRejectsTargetWithoutVersion(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(expectedTargetVersion: null));
    }

    /**
     * Неизвестный вид источника мощи отклоняется.
     *
     * @return void
     */
    public function testRejectsUnknownPowerSource(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(usedPower: [
            'source' => ['kind' => 'source'],
            'value' => ['base' => 3, 'size' => 0],
        ]));
    }

    /**
     * Отрицательная дистанция отклоняется.
     *
     * @return void
     */
    public function testRejectsNegativeDistance(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(distanceIpari: -1));
    }

    /**
     * Размерная дистанция принимается как канон и даёт целое ипари.
     *
     * @return void
     */
    public function testNormalizesDimensionalDistance(): void
    {
        $distance = [
            'type' => 'ipari',
            'value' => ['type' => 'literal', 'value' => ['base' => 2, 'size' => 1]],
        ];
        $body = (new GameSpellCastBody())->parse($this->input(distanceIpari: null, distance: $distance));

        self::assertSame(4, $body['distanceIpari']);
        self::assertSame($distance, $body['distance']);
    }

    /**
     * Размерная дистанция и старое целое не могут расходиться.
     *
     * @return void
     */
    public function testRejectsMismatchedDistance(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(
            distanceIpari: 2,
            distance: [
                'type' => 'ipari',
                'value' => ['type' => 'literal', 'value' => ['base' => 4, 'size' => 0]],
            ],
        ));
    }

    /**
     * Список улучшений нормализуется.
     *
     * @return void
     */
    public function testNormalizesUpgrades(): void
    {
        $body = (new GameSpellCastBody())->parse($this->input(upgrades: [
            ['code' => 'first'],
            ['code' => 'second', 'value' => 2],
        ]));

        self::assertSame([
            ['code' => 'first', 'value' => null, 'sourceKey' => null],
            ['code' => 'second', 'value' => 2, 'sourceKey' => null],
        ], $body['upgrades']);
    }

    /**
     * Ошибочная форма улучшений отклоняется.
     *
     * @return void
     */
    public function testRejectsInvalidUpgrades(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(upgrades: [['code' => 'first', 'value' => -1]]));
    }

    /**
     * Ключ предмета-носителя записи нормализуется.
     *
     * @return void
     */
    public function testNormalizesRecordSourceKey(): void
    {
        $body = (new GameSpellCastBody())->parse($this->input(recordSourceKey: 'inventory:4'));

        self::assertSame('inventory:4', $body['recordSourceKey']);
    }

    /**
     * Ключ носителя записи не в форме inventory отклоняется.
     *
     * @return void
     */
    public function testRejectsInvalidRecordSourceKey(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(recordSourceKey: 'characteristic:magic-power'));
    }

    /**
     * Строка инструмента нормализуется.
     *
     * @return void
     */
    public function testNormalizesInstrument(): void
    {
        $body = (new GameSpellCastBody())->parse($this->input(instrumentInventoryId: 5));

        self::assertSame(5, $body['instrumentInventoryId']);
    }

    /**
     * Неположительная строка инструмента отклоняется.
     *
     * @return void
     */
    public function testRejectsInvalidInstrument(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(instrumentInventoryId: 0));
    }

    /**
     * Направление оси конуса нормализуется целым числом.
     *
     * @return void
     */
    public function testNormalizesAreaDirection(): void
    {
        $body = (new GameSpellCastBody())->parse($this->input(areaDirection: 315));

        self::assertSame(315, $body['areaDirection']);
    }

    /**
     * Направление оси конуса вне 0..359 отклоняется.
     *
     * @return void
     */
    public function testRejectsAreaDirectionOutOfRange(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(areaDirection: 360));
    }

    /**
     * Площадные цели нормализуются списком.
     *
     * @return void
     */
    public function testNormalizesAreaTargets(): void
    {
        $body = (new GameSpellCastBody())->parse($this->input(
            target: null,
            expectedTargetVersion: null,
            noTarget: true,
            targets: [
                ['type' => 'npc', 'id' => 7, 'expectedVersion' => 3],
                ['type' => 'character', 'id' => 4, 'expectedVersion' => 1],
            ],
        ));

        self::assertSame([
            ['type' => 'npc', 'id' => 7, 'expectedVersion' => 3],
            ['type' => 'character', 'id' => 4, 'expectedVersion' => 1],
        ], $body['targets']);
        self::assertNull($body['target']);
    }

    /**
     * Площадная цель без версии отклоняется.
     *
     * @return void
     */
    public function testRejectsAreaTargetWithoutVersion(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(
            target: null,
            expectedTargetVersion: null,
            noTarget: true,
            targets: [['type' => 'npc', 'id' => 7]],
        ));
    }

    /**
     * Одиночная цель и список целей вместе отклоняются.
     *
     * @return void
     */
    public function testRejectsSingleAndAreaTargetsTogether(): void
    {
        $this->expectException(ActionException::class);
        (new GameSpellCastBody())->parse($this->input(
            targets: [['type' => 'npc', 'id' => 7, 'expectedVersion' => 3]],
        ));
    }

    /**
     * Вход для теста.
     *
     * @param array<mixed>|null $parameters Параметры.
     * @param array<mixed>|null $usedPower Мощь.
     * @param array<mixed>|null $target Цель.
     * @param int|null $expectedTargetVersion Версия цели.
     * @param int|null $distanceIpari Дистанция.
     * @param array<mixed> $upgrades Улучшения.
     * @param array<mixed>|null $distance Размерная дистанция.
     * @param string|null $recordSourceKey Носитель записи.
     * @param array<mixed>|null $targets Цели площади.
     * @param bool $noTarget Не подставлять цель по умолчанию.
     * @param int|null $instrumentInventoryId Строка инструмента.
     * @param int|null $areaDirection Направление оси конуса.
     *
     * @return CastGameSpellInput Вход.
     */
    private function input(
        ?array $parameters = null,
        ?array $usedPower = null,
        ?array $target = null,
        ?int $expectedTargetVersion = 2,
        ?int $distanceIpari = 1,
        array $upgrades = [],
        ?array $distance = null,
        ?string $recordSourceKey = null,
        ?array $targets = null,
        bool $noTarget = false,
        ?int $instrumentInventoryId = null,
        ?int $areaDirection = null,
    ): CastGameSpellInput {
        return new CastGameSpellInput(
            1,
            5,
            'cast-1',
            1,
            4,
            ['type' => 'character', 'id' => 3],
            'lightning-strike',
            'arcanist',
            $parameters ?? ['x' => ['base' => 4, 'size' => 0], 'bonus' => 2],
            $usedPower ?? [
                'source' => ['kind' => 'item', 'inventoryId' => 9],
                'value' => ['base' => 3, 'size' => 0],
            ],
            $noTarget ? null : $expectedTargetVersion,
            $noTarget ? null : ($target ?? ['type' => 'npc', 'id' => 7]),
            $distanceIpari,
            $upgrades,
            null,
            $distance,
            $recordSourceKey,
            $targets,
            $instrumentInventoryId,
            $areaDirection,
        );
    }
}
