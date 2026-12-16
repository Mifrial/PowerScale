<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardDeck\Service;

use Mifrial\Cards\Card\Dto\ManifestMode;
use Mifrial\Cards\Card\Dto\RuleSetManifest;
use Mifrial\Cards\Card\Exception\CardInvalidException;
use Mifrial\Cards\Card\Exception\CardNotFoundException;
use Mifrial\Cards\Card\Interface\Service\IRuleSetManifests;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryNew;
use Mifrial\Cards\CardDeck\Dto\CardDeckEntryRecord;
use Mifrial\Cards\CardDeck\Dto\CardDeckRecord;
use Mifrial\Cards\CardSet\Constant\CardDefinitionLimits;
use Mifrial\Cards\CardSet\Dto\CardDefinitionRecord;
use Mifrial\Cards\CardSet\Dto\CardSetRecord;
use Mifrial\Core\Kernel\Value\JsonObject;

/**
 * Правила проверки колоды, её типа и состава без SQL и привязки к системам.
 */
final class CardDeckRules
{
    private const COUNT_MAX = 2147483647;

    /**
     * Создаёт правила.
     *
     * @param IRuleSetManifests $ruleSetManifests Манифесты систем правил.
     *
     * @return void
     */
    public function __construct(
        private readonly IRuleSetManifests $ruleSetManifests,
    ) {
    }

    /**
     * Нормализует название колоды.
     *
     * @param string $raw Название.
     *
     * @return string Название после trim.
     *
     * @throws CardInvalidException Если пусто или длиннее лимита.
     */
    public function normalizeName(string $raw): string
    {
        $name = trim($raw);
        if ($name === '' || mb_strlen($name, 'UTF-8') > CardDefinitionLimits::NAME_MAX) {
            throw new CardInvalidException('Card deck name is invalid', null, ['field' => 'name']);
        }

        return $name;
    }

    /**
     * Проверяет активность системы и режима при создании колоды.
     *
     * @param string $rulesetRaw Код системы.
     * @param string $modeRaw Код режима.
     *
     * @return array{ruleset: string, mode: string} Нормализованный тип.
     *
     * @throws CardNotFoundException Если системы правил нет.
     * @throws CardInvalidException Если система или режим выключены либо режим неизвестен.
     */
    public function resolveCreateType(string $rulesetRaw, string $modeRaw): array
    {
        $ruleset = trim($rulesetRaw);
        $record = $this->ruleSetManifests->getByCode($ruleset);
        if (!$record->isActive()) {
            throw new CardInvalidException('Card ruleset is inactive', null, ['field' => 'ruleset']);
        }

        $mode = $this->findMode($record->getManifest(), $modeRaw);
        if ($mode === null || !$mode->isActive()) {
            throw new CardInvalidException('Card deck mode is invalid or inactive', null, ['field' => 'mode']);
        }

        return ['ruleset' => $ruleset, 'mode' => $modeRaw];
    }

    /**
     * Возвращает выключенное поле типа колоды или null.
     *
     * @param CardDeckRecord $deck Колода.
     *
     * @return string|null Поле `ruleset`/`mode` или null при активном типе.
     */
    public function getDisabledTypeField(CardDeckRecord $deck): ?string
    {
        $record = $this->ruleSetManifests->getByCode($deck->getRuleset());
        if (!$record->isActive()) {
            return 'ruleset';
        }

        $mode = $this->findMode($record->getManifest(), $deck->getMode());
        if ($mode === null || !$mode->isActive()) {
            return 'mode';
        }

        return null;
    }

    /**
     * Разбирает и строго проверяет JSON-список состава.
     *
     * @param mixed $raw Значение поля entries.
     *
     * @return array<int, CardDeckEntryNew> Записи.
     *
     * @throws CardInvalidException Если форма, элементы или дубли неверны.
     */
    public function parseEntries(mixed $raw): array
    {
        if (!is_array($raw) || !array_is_list($raw)) {
            throw new CardInvalidException('Card deck entries must be a list', null, ['field' => 'entries']);
        }

        $entries = [];
        $seen = [];
        foreach ($raw as $index => $element) {
            $entries[] = $this->parseEntry($element, $index, $seen);
        }

        return $entries;
    }

    /**
     * Проверяет, что состав полностью не изменился при выключенном типе.
     *
     * @param array<int, CardDeckEntryNew> $entries Новые записи.
     * @param array<int, CardDeckEntryRecord> $storedEntries Сохранённые записи.
     * @param string $field Поле выключенного типа.
     *
     * @return void
     *
     * @throws CardInvalidException Если состав отличается.
     */
    public function assertEntriesUnchanged(array $entries, array $storedEntries, string $field): void
    {
        $incoming = $this->collectNewCounts($entries);
        $stored = $this->collectStoredCounts($storedEntries);
        ksort($incoming);
        ksort($stored);
        if ($incoming !== $stored) {
            throw new CardInvalidException('Card deck type is inactive', null, ['field' => $field]);
        }
    }

    /**
     * Проверяет записи состава при активном типе колоды.
     *
     * @param CardDeckRecord $deck Колода.
     * @param array<int, CardDeckEntryNew> $entries Новые записи.
     * @param array<int, CardDeckEntryRecord> $storedEntries Сохранённые записи.
     * @param array<int, CardDefinitionRecord> $definitions Определения по id.
     * @param array<int, CardSetRecord> $sets Наборы по id.
     *
     * @return void
     *
     * @throws CardInvalidException Если запись недопустима.
     */
    public function validateEntries(
        CardDeckRecord $deck,
        array $entries,
        array $storedEntries,
        array $definitions,
        array $sets,
    ): void {
        $saved = $this->collectStoredCounts($storedEntries);
        foreach ($entries as $index => $entry) {
            $this->validateEntry($deck, $index, $entry, $saved, $definitions, $sets);
        }
    }

    /**
     * Разбирает один элемент списка состава.
     *
     * @param mixed $element Элемент.
     * @param int $index Индекс.
     * @param array<int, true> $seen Уже встреченные определения.
     *
     * @return CardDeckEntryNew Запись.
     *
     * @throws CardInvalidException Если элемент недопустим.
     */
    private function parseEntry(mixed $element, int $index, array &$seen): CardDeckEntryNew
    {
        $map = $this->getEntryMap($element, $index);
        $this->assertEntryKeys($map, $index);
        $definitionId = $map['definitionId'];
        $count = $map['count'];
        if (!is_int($definitionId) || $definitionId < 1) {
            $this->invalidEntry($index, 'definitionId', 'Card definitionId is invalid');
        }

        if (!is_int($count) || $count < 1 || $count > self::COUNT_MAX) {
            $this->invalidEntry($index, 'count', 'Card count is invalid');
        }

        if (isset($seen[$definitionId])) {
            $this->invalidEntry($index, 'definitionId', 'Card definition is duplicated');
        }

        $seen[$definitionId] = true;

        return CardDeckEntryNew::fromNormalized(['definitionId' => $definitionId, 'count' => $count]);
    }

    /**
     * Приводит элемент к карте ровно с двумя ключами.
     *
     * @param mixed $element Элемент списка.
     * @param int $index Индекс.
     *
     * @return array<string, mixed> Карта элемента.
     *
     * @throws CardInvalidException Если элемент не объект.
     */
    private function getEntryMap(mixed $element, int $index): array
    {
        if ($element instanceof JsonObject) {
            $map = $element->getMembers();
        } elseif (is_array($element) && $element !== [] && !array_is_list($element)) {
            $map = $element;
        } else {
            $this->invalidEntry($index, 'definitionId', 'Card deck entry must be an object');
        }

        return $map;
    }

    /**
     * Проверяет точный набор ключей элемента состава.
     *
     * @param array<string|int, mixed> $map Карта.
     * @param int $index Индекс.
     *
     * @return void
     *
     * @throws CardInvalidException Если ключ отсутствует или лишний.
     */
    private function assertEntryKeys(array $map, int $index): void
    {
        if (!array_key_exists('definitionId', $map)) {
            $this->invalidEntry($index, 'definitionId', 'Card definitionId is missing');
        }

        if (!array_key_exists('count', $map)) {
            $this->invalidEntry($index, 'count', 'Card count is missing');
        }

        if (count($map) !== 2) {
            $this->invalidEntry($index, 'definitionId', 'Card deck entry has unknown keys');
        }
    }

    /**
     * Проверяет одну запись состава по определениям и наборам.
     *
     * @param CardDeckRecord $deck Колода.
     * @param int $index Индекс записи.
     * @param CardDeckEntryNew $entry Запись.
     * @param array<int, int> $saved Сохранённые количества по definitionId.
     * @param array<int, CardDefinitionRecord> $definitions Определения.
     * @param array<int, CardSetRecord> $sets Наборы.
     *
     * @return void
     *
     * @throws CardInvalidException Если запись недопустима.
     */
    private function validateEntry(
        CardDeckRecord $deck,
        int $index,
        CardDeckEntryNew $entry,
        array $saved,
        array $definitions,
        array $sets,
    ): void {
        $definitionId = $entry->getDefinitionId();
        $definition = $definitions[$definitionId] ?? null;
        if (!$definition instanceof CardDefinitionRecord) {
            $this->invalidEntry($index, 'definitionId', 'Card definition was not found');
        }

        $set = $sets[$definition->getSetId()] ?? null;
        if (!$set instanceof CardSetRecord || $set->getRuleset() !== $deck->getRuleset()) {
            $this->invalidEntry($index, 'definitionId', 'Card set ruleset is invalid');
        }

        if ($definition->isActive() && $set->isActive()) {
            return;
        }

        $this->validateInactiveEntry($index, $entry, $saved);
    }

    /**
     * Проверяет stale-запись при активном типе колоды.
     *
     * @param int $index Индекс.
     * @param CardDeckEntryNew $entry Запись.
     * @param array<int, int> $saved Сохранённые количества.
     *
     * @return void
     *
     * @throws CardInvalidException Если запись новая или её количество изменено.
     */
    private function validateInactiveEntry(int $index, CardDeckEntryNew $entry, array $saved): void
    {
        $definitionId = $entry->getDefinitionId();
        if (!array_key_exists($definitionId, $saved)) {
            $this->invalidEntry($index, 'definitionId', 'Card definition or set is inactive');
        }

        if ($saved[$definitionId] !== $entry->getCount()) {
            $this->invalidEntry($index, 'count', 'Inactive card count cannot be changed');
        }
    }

    /**
     * Находит режим манифеста по точному коду.
     *
     * @param RuleSetManifest $manifest Манифест.
     * @param string $mode Код режима.
     *
     * @return ManifestMode|null Режим или null.
     */
    private function findMode(RuleSetManifest $manifest, string $mode): ?ManifestMode
    {
        foreach ($manifest->getModes() as $manifestMode) {
            if ($manifestMode->getCode() === $mode) {
                return $manifestMode;
            }
        }

        return null;
    }

    /**
     * Собирает карту definitionId → count из новых записей.
     *
     * @param array<int, CardDeckEntryNew> $entries Записи.
     *
     * @return array<int, int> Карта количеств.
     */
    private function collectNewCounts(array $entries): array
    {
        $counts = [];
        foreach ($entries as $entry) {
            $counts[$entry->getDefinitionId()] = $entry->getCount();
        }

        return $counts;
    }

    /**
     * Собирает карту definitionId → count из сохранённых записей.
     *
     * @param array<int, CardDeckEntryRecord> $entries Записи.
     *
     * @return array<int, int> Карта количеств.
     */
    private function collectStoredCounts(array $entries): array
    {
        $counts = [];
        foreach ($entries as $entry) {
            $counts[$entry->getDefinitionId()] = $entry->getCount();
        }

        return $counts;
    }

    /**
     * Бросает ошибку поля элемента состава.
     *
     * @param int $index Индекс.
     * @param string $field Имя поля.
     * @param string $message Сообщение.
     *
     * @return never
     *
     * @throws CardInvalidException Всегда.
     */
    private function invalidEntry(int $index, string $field, string $message): never
    {
        throw new CardInvalidException($message, null, ['field' => 'entries.' . $index . '.' . $field]);
    }
}
