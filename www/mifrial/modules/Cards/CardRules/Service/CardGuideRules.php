<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardRules\Service;

use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\ICardHtmlSanitizer;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardRules\Constant\CardGuideLimits;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionNew;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionPatch;
use Mifrial\Cards\CardRules\Dto\CardGuideSectionRecord;

/**
 * Правила валидации и нормализации разделов справочника правил игр.
 */
final class CardGuideRules
{
    /**
     * Создаёт правила.
     *
     * @param IRuleSetManifests $ruleSetManifests Системы правил.
     * @param ICardHtmlSanitizer $htmlSanitizer Публичный санитайзер HTML.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $ruleSetManifests,
        private readonly ICardHtmlSanitizer $htmlSanitizer,
    ) {
    }

    /**
     * Проверяет существование системы и возвращает её код без пробелов.
     *
     * @param string $ruleset Код системы.
     *
     * @return string Нормализованный код.
     *
     * @throws CardNotFoundException Если системы нет.
     */
    public function normalizeRuleset(string $ruleset): string
    {
        $code = trim($ruleset);
        $this->ruleSetManifests->getByCode($code);

        return $code;
    }

    /**
     * Проверяет и нормализует новый раздел.
     *
     * @param CardGuideSectionNew $new Сырые поля.
     *
     * @return CardGuideSectionNew Нормализованные поля.
     */
    public function prepareNew(CardGuideSectionNew $new): CardGuideSectionNew
    {
        $ruleset = $this->normalizeRuleset($new->getRuleset());
        $title = $this->normalizeTitle($new->getTitle());
        $html = $this->normalizeHtml($new->getHtml());
        $position = $new->getPosition();
        if ($position !== null) {
            $position = $this->normalizePosition($position);
        }

        return CardGuideSectionNew::fromNormalized([
            'ruleset' => $ruleset,
            'title' => $title,
            'html' => $html,
            'position' => $position,
        ]);
    }

    /**
     * Проверяет и нормализует полную правку раздела.
     *
     * @param CardGuideSectionPatch $patch Сырые поля.
     *
     * @return CardGuideSectionPatch Нормализованные поля.
     */
    public function preparePatch(CardGuideSectionPatch $patch): CardGuideSectionPatch
    {
        return CardGuideSectionPatch::fromNormalized([
            'title' => $this->normalizeTitle($patch->getTitle()),
            'html' => $this->normalizeHtml($patch->getHtml()),
        ]);
    }

    /**
     * Проверяет позицию раздела 0..POSITION_MAX.
     *
     * @param int $position Позиция.
     *
     * @return int Проверенная позиция.
     *
     * @throws CardInvalidException Если позиция вне диапазона.
     */
    public function normalizePosition(int $position): int
    {
        if ($position < 0 || $position > CardGuideLimits::POSITION_MAX) {
            throw new CardInvalidException('Card guide section position is invalid', null, ['field' => 'position']);
        }

        return $position;
    }

    /**
     * Проверяет, что ids — точная перестановка всех разделов системы.
     *
     * @param array<int|string, mixed> $ids Входной список id.
     * @param array<int, CardGuideSectionRecord> $existing Разделы системы.
     *
     * @return array<int, int> Проверенный список в переданном порядке.
     *
     * @throws CardInvalidException Если есть дубли, чужие или пропущенные id.
     */
    public function normalizeReorderIds(array $ids, array $existing): array
    {
        if (!array_is_list($ids)) {
            $this->reorderInvalid();
        }

        $normalized = [];
        $seen = [];
        foreach ($ids as $id) {
            if (!is_int($id) || $id < 1 || isset($seen[$id])) {
                $this->reorderInvalid();
            }

            $seen[$id] = true;
            $normalized[] = $id;
        }

        $existingIds = [];
        foreach ($existing as $record) {
            $existingIds[] = $record->getId();
        }

        $expected = $existingIds;
        $actual = $normalized;
        sort($expected);
        sort($actual);
        if ($expected !== $actual) {
            $this->reorderInvalid();
        }

        return $normalized;
    }

    /**
     * Нормализует заголовок раздела.
     *
     * @param string $title Заголовок.
     *
     * @return string Проверенный заголовок.
     *
     * @throws CardInvalidException Если пустой или длинный.
     */
    private function normalizeTitle(string $title): string
    {
        $normalized = trim($title);
        if ($normalized === '' || mb_strlen($normalized, 'UTF-8') > CardGuideLimits::TITLE_MAX) {
            throw new CardInvalidException('Card guide section title is invalid', null, ['field' => 'title']);
        }

        return $normalized;
    }

    /**
     * Проверяет сырой лимит, санитизирует HTML, проверяет непустоту и итоговый лимит.
     *
     * @param string $html Исходный HTML.
     *
     * @return string Очищенный HTML.
     *
     * @throws CardInvalidException Если пустой, опасный или длинный.
     */
    private function normalizeHtml(string $html): string
    {
        if (mb_strlen($html, 'UTF-8') > CardGuideLimits::HTML_MAX) {
            throw new CardInvalidException('Card guide section html is too long', null, ['field' => 'html']);
        }

        $sanitized = $this->htmlSanitizer->sanitize($html);
        if (mb_strlen($sanitized, 'UTF-8') > CardGuideLimits::HTML_MAX) {
            throw new CardInvalidException('Card guide section html is too long', null, ['field' => 'html']);
        }

        if ($this->htmlSanitizer->isEmpty($sanitized)) {
            throw new CardInvalidException('Card guide section html is empty', null, ['field' => 'html']);
        }

        return $sanitized;
    }

    /**
     * Бросает ошибку неверной перестановки.
     *
     * @return never
     *
     * @throws CardInvalidException Всегда.
     */
    private function reorderInvalid(): never
    {
        throw new CardInvalidException('Card guide section order is invalid', null, ['field' => 'ids']);
    }
}
