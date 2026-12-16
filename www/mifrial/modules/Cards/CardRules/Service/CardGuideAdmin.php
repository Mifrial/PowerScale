<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionNew;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionPatch;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionRecord;
use Mifrial\Cards\CardRules\Interface\Service\ICardGuideAdmin;
use Mifrial\Cards\CardRules\Repository\CardGuideSectionRepository;
use Mifrial\Core\Kernel\Interface\Service\ITransactionRunner;

/**
 * Админский сценарий разделов справочника правил игр.
 */
final class CardGuideAdmin implements ICardGuideAdmin
{
    /**
     * Создаёт сервис.
     *
     * @param CardGuideSectionRepository $sectionRepository Разделы.
     * @param CardGuideRules $guideRules Правила и проверка системы.
     * @param ITransactionRunner $transactionRunner Транзакции.
     *
     * @return void
     */
    public function __construct(
        private readonly CardGuideSectionRepository $sectionRepository,
        private readonly CardGuideRules $guideRules,
        private readonly ITransactionRunner $transactionRunner,
    ) {
    }

    /**
     * Возвращает все разделы системы, включая выключенные.
     *
     * @param string $ruleset Код системы правил.
     *
     * @return array<int, CardGuideSectionRecord> Разделы.
     */
    public function getSections(string $ruleset): array
    {
        $code = $this->guideRules->normalizeRuleset($ruleset);

        return $this->sectionRepository->findByRuleset($code, true);
    }

    /**
     * Возвращает раздел по id.
     *
     * @param int $id Идентификатор.
     *
     * @return CardGuideSectionRecord Раздел.
     */
    public function getSection(int $id): CardGuideSectionRecord
    {
        return $this->sectionRepository->getById($id);
    }

    /**
     * Создаёт раздел с авто-позицией или явной позицией.
     *
     * @param CardGuideSectionNew $new Поля раздела.
     *
     * @return CardGuideSectionRecord Созданный раздел.
     */
    public function createSection(CardGuideSectionNew $new): CardGuideSectionRecord
    {
        $normalized = $this->guideRules->prepareNew($new);
        $position = $normalized->getPosition();
        if ($position === null) {
            $position = $this->nextPosition($normalized->getRuleset());
        }

        $this->guideRules->normalizePosition($position);
        $sectionId = $this->sectionRepository->add($normalized, $position, true);

        return $this->sectionRepository->getById($sectionId);
    }

    /**
     * Обновляет заголовок и HTML раздела.
     *
     * @param int $id Идентификатор.
     * @param CardGuideSectionPatch $patch Полная форма.
     *
     * @return CardGuideSectionRecord Обновлённый раздел.
     */
    public function updateSection(int $id, CardGuideSectionPatch $patch): CardGuideSectionRecord
    {
        $normalized = $this->guideRules->preparePatch($patch);
        $this->sectionRepository->getById($id);
        $this->sectionRepository->updateTitleHtml($id, $normalized->getTitle(), $normalized->getHtml());

        return $this->sectionRepository->getById($id);
    }

    /**
     * Меняет активность раздела.
     *
     * @param int $id Идентификатор.
     * @param bool $active Флаг.
     *
     * @return CardGuideSectionRecord Обновлённый раздел.
     */
    public function setSectionActive(int $id, bool $active): CardGuideSectionRecord
    {
        $this->sectionRepository->getById($id);
        $this->sectionRepository->setActive($id, $active);

        return $this->sectionRepository->getById($id);
    }

    /**
     * Переставляет все разделы системы в заданном порядке.
     *
     * @param string $ruleset Код системы правил.
     * @param array<int, int> $ids Полная перестановка id.
     *
     * @return void
     */
    public function reorderSections(string $ruleset, array $ids): void
    {
        $code = $this->guideRules->normalizeRuleset($ruleset);
        $existing = $this->sectionRepository->findByRuleset($code, true);
        $orderedIds = $this->guideRules->normalizeReorderIds($ids, $existing);
        $this->transactionRunner->run(function () use ($orderedIds): void {
            foreach ($orderedIds as $index => $sectionId) {
                $this->sectionRepository->setPosition($sectionId, $index + 1);
            }
        });
    }

    /**
     * Вставляет начальные разделы, если у системы ещё нет ни одного раздела.
     *
     * @param string $ruleset Код системы правил.
     * @param array<int, CardGuideSectionNew> $sections Разделы.
     *
     * @return bool true, если вставлены.
     */
    public function ensureInitialSections(string $ruleset, array $sections): bool
    {
        $code = $this->guideRules->normalizeRuleset($ruleset);
        if ($this->sectionRepository->hasAnyForRuleset($code)) {
            return false;
        }

        $prepared = $this->prepareInitialSections($code, $sections);
        $this->transactionRunner->run(function () use ($prepared): void {
            foreach ($prepared as $item) {
                $this->sectionRepository->add($item['section'], $item['position'], true);
            }
        });

        return true;
    }

    /**
     * Валидирует все начальные разделы до транзакции.
     *
     * @param string $ruleset Нормализованный код системы.
     * @param array<int, CardGuideSectionNew> $sections Разделы.
     *
     * @return array<int, array{section: CardGuideSectionNew, position: int}> Подготовленные элементы.
     *
     * @throws CardInvalidException Если раздел невалиден или относится к другой системе.
     */
    private function prepareInitialSections(string $ruleset, array $sections): array
    {
        $prepared = [];
        foreach (array_values($sections) as $index => $section) {
            $normalized = $this->guideRules->prepareNew($section);
            if ($normalized->getRuleset() !== $ruleset) {
                throw new CardInvalidException('Card guide section ruleset mismatch', null, ['field' => 'ruleset']);
            }

            $position = $normalized->getPosition() ?? $index + 1;
            $this->guideRules->normalizePosition($position);
            $prepared[] = ['section' => $normalized, 'position' => $position];
        }

        return $prepared;
    }

    /**
     * Вычисляет следующую позицию по всем разделам системы, включая выключенные.
     *
     * @param string $ruleset Код системы правил.
     *
     * @return int Позиция max + 1.
     */
    private function nextPosition(string $ruleset): int
    {
        $maxPosition = 0;
        foreach ($this->sectionRepository->findByRuleset($ruleset, true) as $record) {
            $maxPosition = max($maxPosition, $record->getPosition());
        }

        return $maxPosition + 1;
    }
}
