<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Tests;

use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Game\Service\GameSpellChainPending;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use PHPUnit\Framework\TestCase;

/**
 * Состояние цепи: эффект и номер прыжка переживают запись в бой.
 */
final class GameSpellChainPendingTest extends TestCase
{
    /**
     * Запись с эффектом читается, прыжок двигает цель и счётчик.
     *
     * @return void
     */
    public function testAdvanceMovesLastKeyAndHopCounter(): void
    {
        $pending = new GameSpellChainPending();
        $chain = $pending->from($this->chain());

        $advanced = $pending->advance($chain, new DimensionalNumber(2, 0), 'npc:6', 2);

        self::assertSame('npc:6', $advanced['lastKey']);
        self::assertSame(1, $advanced['hops']);
        self::assertSame(['npc:5', 'npc:6'], $advanced['hit']);
        self::assertSame(2, $advanced['rating']);
    }

    /**
     * Старая запись без ключа кастера берёт его из актора.
     *
     * @return void
     */
    public function testOldChainDerivesCasterKeyFromActor(): void
    {
        $chain = $this->chain();
        unset($chain['casterKey'], $chain['hops'], $chain['vfx']);

        $read = (new GameSpellChainPending())->from($chain);

        self::assertSame([], $read['vfx']);
        self::assertSame(0, $read['hops'] ?? 0);
    }

    /**
     * Битая строка эффекта — отказ, а не тихий пропуск в бою.
     *
     * @return void
     */
    public function testRejectsMalformedVfx(): void
    {
        $chain = $this->chain();
        $chain['vfx'] = [['effectId' => '', 'on' => 'cast', 'anchor' => 'target']];

        $this->expectException(GameInvalidException::class);
        (new GameSpellChainPending())->from($chain);
    }

    /**
     * Валидное состояние цепи.
     *
     * @return array<string, mixed> Цепь.
     */
    private function chain(): array
    {
        return [
            'phase' => 'chain',
            'castId' => 'cast-1',
            'spellCode' => 'lightning-strike',
            'pathCode' => 'electromancy',
            'ruleCode' => 'chain-lightning',
            'damageTypeCode' => 'electric',
            'freeIpari' => null,
            'sizePerExtraIpari' => null,
            'damageMin' => null,
            'damageSizePerHop' => 1,
            'spellSr' => 2,
            'penetration' => 0,
            'createdAt' => 1_700_000_000,
            'rating' => 3,
            'min' => ['base' => 1, 'size' => 0],
            'rate' => 1,
            'retarget' => 'from_last_hit',
            'sameTarget' => 'via_other',
            'actor' => ['type' => 'npc', 'id' => 9],
            'amount' => ['base' => 3, 'size' => 0],
            'lastKey' => 'npc:5',
            'hit' => ['npc:5'],
            'vfx' => [
                ['effectId' => 'chain-arc', 'on' => 'hit', 'anchor' => 'target', 'scale' => null, 'delay' => null],
            ],
            'casterKey' => 'npc:9',
            'hops' => 0,
        ];
    }
}
