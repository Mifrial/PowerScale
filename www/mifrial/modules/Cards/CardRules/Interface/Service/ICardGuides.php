<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Interface\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionRecord;

/**
 * Публичный порт чтения справочника правил игр.
 */
interface ICardGuides
{
    /**
     * Возвращает активные разделы существующей системы в порядке position, id.
     *
     * @param string $ruleset Код системы правил.
     *
     * @return array<int, CardGuideSectionRecord> Разделы.
     *
     * @throws CardNotFoundException Если системы нет.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     * @throws CardInvalidException Если строки или выборка битые.
     */
    public function getSections(string $ruleset): array;
}
