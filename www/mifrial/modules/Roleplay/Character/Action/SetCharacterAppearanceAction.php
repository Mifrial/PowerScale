<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Action;

use Mifrial\Core\Kernel\Interface\Action\IActionHandler;
use Mifrial\Roleplay\Character\Dto\Action\SetCharacterAppearanceInput;
use Mifrial\Roleplay\Character\Service\CharacterRead;

/**
 * Косметическая внешность персонажа: манекен с цветом или набор кадров.
 */
final class SetCharacterAppearanceAction implements IActionHandler
{
    /**
     * Создаёт обработчик.
     *
     * @param CharacterRead $characterRead Сценарий.
     *
     * @return void
     */
    public function __construct(
        private readonly CharacterRead $characterRead,
    ) {
    }

    /**
     * Пишет выбор владельца.
     *
     * @param SetCharacterAppearanceInput $input JSON.
     *
     * @return array<string, mixed> Сохранённая внешность.
     */
    public function handle(SetCharacterAppearanceInput $input): array
    {
        return $this->characterRead->setAppearance($input);
    }
}
