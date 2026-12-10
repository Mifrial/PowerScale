<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use Mifrial\Core\Kernel\Dto\RequestActor;
use Mifrial\Core\Kernel\Value\DateTime;
use Mifrial\Roleplay\Character\Dto\CharacterAppearance;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Exception\CharacterNotFoundException;
use Mifrial\Roleplay\Character\Repository\CharacterRepository;

/**
 * Запись косметического выбора: внешность меняется без новой версии листа.
 *
 * Внешность не участвует в правилах и модерации, поэтому пишется отдельно от
 * сохранения листа: иначе смена цвета тянула бы новый снимок и повторное
 * одобрение.
 */
final class CharacterAppearanceWriter
{
    /**
     * Создаёт запись.
     *
     * @param CharacterRepository $characters Строки персонажей.
     *
     * @return void
     */
    public function __construct(
        private readonly CharacterRepository $characters,
    ) {
    }

    /**
     * Пишет внешность владельца.
     *
     * @param RequestActor $actor Актор запроса.
     * @param int $characterId Персонаж.
     * @param mixed $value Сырой выбор из JSON.
     *
     * @return CharacterAppearance Сохранённое значение.
     *
     * @throws CharacterNotFoundException Если лист чужой или его нет.
     * @throws CharacterInvalidException Если строка листа битая.
     */
    public function write(RequestActor $actor, int $characterId, mixed $value): CharacterAppearance
    {
        $record = $this->characters->getById($characterId);
        if ($record->getOwnerId() !== $actor->getUserId()) {
            throw new CharacterNotFoundException();
        }

        $appearance = CharacterAppearance::resolve($value, $record->getId());
        $choices = $record->getChoices();
        $choices['appearance'] = $appearance->toArray();
        $this->characters->replaceChoices($characterId, $choices, DateTime::now());

        return $appearance;
    }
}
