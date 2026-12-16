<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Interface\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionNew;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionPatch;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionRecord;

/**
 * Админский порт разделов справочника правил игр.
 */
interface ICardGuideAdmin
{
    /**
     * Возвращает все разделы системы, включая выключенные, в порядке position, id.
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

    /**
     * Возвращает раздел по id, включая выключенный.
     *
     * @param int $id Идентификатор.
     *
     * @return CardGuideSectionRecord Раздел.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если строка битая.
     */
    public function getSection(int $id): CardGuideSectionRecord;

    /**
     * Создаёт раздел с авто-позицией или явной позицией.
     *
     * @param CardGuideSectionNew $new Поля раздела.
     *
     * @return CardGuideSectionRecord Созданный раздел.
     *
     * @throws CardNotFoundException Если системы нет.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     * @throws CardInvalidException Если данные неверны или запись не удалась.
     */
    public function createSection(CardGuideSectionNew $new): CardGuideSectionRecord;

    /**
     * Обновляет заголовок и HTML раздела.
     *
     * @param int $id Идентификатор.
     * @param CardGuideSectionPatch $patch Полная форма.
     *
     * @return CardGuideSectionRecord Обновлённый раздел.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если данные неверны или запись не удалась.
     */
    public function updateSection(int $id, CardGuideSectionPatch $patch): CardGuideSectionRecord;

    /**
     * Меняет активность раздела.
     *
     * @param int $id Идентификатор.
     * @param bool $active Флаг.
     *
     * @return CardGuideSectionRecord Обновлённый раздел.
     *
     * @throws CardNotFoundException Если строки нет.
     * @throws CardInvalidException Если запись не удалась.
     */
    public function setSectionActive(int $id, bool $active): CardGuideSectionRecord;

    /**
     * Переставляет все разделы системы в заданном порядке (позиции 1..N).
     *
     * @param string $ruleset Код системы правил.
     * @param array<int, int> $ids Полная перестановка id разделов.
     *
     * @return void
     *
     * @throws CardNotFoundException Если системы нет.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     * @throws CardInvalidException Если список id неверен или запись не удалась.
     */
    public function reorderSections(string $ruleset, array $ids): void;

    /**
     * Вставляет начальные разделы, только если у системы ещё нет ни одного раздела.
     *
     * @param string $ruleset Код системы правил.
     * @param array<int, CardGuideSectionNew> $sections Разделы.
     *
     * @return bool true, если разделы вставлены; false — уже были.
     *
     * @throws CardNotFoundException Если системы нет.
     * @throws RuleSetManifestInvalidException Если stored-манифест битый.
     * @throws CardInvalidException Если данные неверны или запись не удалась.
     */
    public function ensureInitialSections(string $ruleset, array $sections): bool;
}
