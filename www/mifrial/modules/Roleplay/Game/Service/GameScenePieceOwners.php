<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Repository\GameCharacterRepository;

/**
 * Владелец строки персонажа для фильтрации скрытых фигур.
 *
 * В `game_piece` лежит `game_character.id`, а не `Character` id; SSE-фильтр
 * должен знать владельца заранее, потому что снятой фигуры в таблице уже нет.
 */
final class GameScenePieceOwners
{
    /**
     * Создаёт разбор.
     *
     * @param GameCharacterRepository $characters Строки персонажей.
     *
     * @return void
     */
    public function __construct(private readonly GameCharacterRepository $characters)
    {
    }

    /**
     * Id строки персонажа → владелец.
     *
     * @param int $gameId Игра.
     * @param array<int, GamePieceRecord> $pieces Фигуры.
     *
     * @return array<int, int> Владельцы.
     */
    public function map(int $gameId, array $pieces): array
    {
        $wanted = [];
        foreach ($pieces as $piece) {
            if ($piece->getActorKind() === 'character' && $piece->getActorId() !== null) {
                $wanted[$piece->getActorId()] = true;
            }
        }

        if ($wanted === []) {
            return [];
        }

        $owners = [];
        foreach ($this->characters->getListByGame($gameId, null) as $record) {
            if (isset($wanted[$record->getId()])) {
                $owners[$record->getId()] = $record->getCharacterOwnerId();
            }
        }

        return $owners;
    }
}
