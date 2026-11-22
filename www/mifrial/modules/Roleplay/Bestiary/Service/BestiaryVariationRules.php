<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Bestiary\Service;

use Mifrial\Roleplay\Bestiary\Exception\BestiaryInvalidException;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Throwable;

/**
 * Проверка пары мир/ревизия для вариации пака через публичный порт RuleSpace.
 */
final class BestiaryVariationRules
{
    /**
     * Создаёт проверку.
     *
     * @param IRuleSpaces $ruleSpaces Пространства правил.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSpaces $ruleSpaces,
    ) {
    }

    /**
     * Возвращает актуальный код мира для проверенной пары.
     *
     * @param int $spaceId Мир.
     * @param int $revision Ревизия.
     *
     * @return string Код мира.
     *
     * @throws BestiaryInvalidException Если мир неактивен или ревизии нет.
     */
    public function resolve(int $spaceId, int $revision): string
    {
        try {
            $world = $this->ruleSpaces->get($spaceId);
            $this->ruleSpaces->getRevision($spaceId, $revision);
        } catch (Throwable $exception) {
            throw new BestiaryInvalidException('Variation rules space or revision was not found', $exception);
        }

        if (!$world->isActive()) {
            throw new BestiaryInvalidException('Variation rules space is inactive');
        }

        return $world->getCode();
    }
}
