<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterAbilityChoice;
use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\CharacterEffectiveItems;
use Mifrial\Roleplay\Game\Dto\GameSpellCastInstrument;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;

/**
 * Выбранный предмет-инструмент: строка инвентаря и эффективный spec.
 */
final class GameSpellCastInstrumentResolver
{
    /**
     * Кодовый признак магического инструмента.
     */
    public const KEYWORD = 'spell-instrument';

    private readonly CharacterEffectiveItems $items;

    /**
     * Создаёт резолвер.
     *
     * @return void
     */
    public function __construct()
    {
        $this->items = new CharacterEffectiveItems();
    }

    /**
     * Разрешает инструмент по id строки инвентаря.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $choicesDocument Сырые выборы кастера.
     * @param CharacterChoices $model Выборы кастера.
     * @param int|null $inventoryId Строка или null.
     *
     * @return GameSpellCastInstrument|null Инструмент или null.
     *
     * @throws GameInvalidException Если строка чужая, не экипирована или не инструмент.
     */
    public function resolve(
        CharacterRuleSlice $slice,
        array $choicesDocument,
        CharacterChoices $model,
        ?int $inventoryId,
    ): ?GameSpellCastInstrument {
        if ($inventoryId === null) {
            return null;
        }

        $row = $this->row($choicesDocument, $inventoryId);
        $ruleCode = $row['ruleCode'] ?? null;
        if (!is_string($ruleCode) || $ruleCode === '') {
            throw new GameInvalidException('Game spell instrument is invalid');
        }

        $rule = $slice->findLive($ruleCode);
        $base = $rule?->getSpec();
        if ($rule === null || $rule->isSpecBroken() || !$base instanceof ItemSpec) {
            throw new GameInvalidException('Game spell instrument is unknown');
        }

        $equipped = ($row['equipped'] ?? false) === true;
        if (!$equipped && !$base->isInnate()) {
            throw new GameInvalidException('Game spell instrument is not equipped');
        }

        if (!in_array(self::KEYWORD, $rule->getKeywordCodes(), true)) {
            throw new GameInvalidException('Game spell instrument is not an instrument');
        }

        $spec = $this->items->forItem(
            $slice,
            $model->getRaceCode(),
            $this->abilities($model),
            $ruleCode,
            $this->modifiers($row),
        );
        if ($spec === null) {
            throw new GameInvalidException('Game spell instrument is invalid');
        }

        return new GameSpellCastInstrument(
            $inventoryId,
            $ruleCode,
            $rule->getName(),
            $spec->getSpellEffects(),
        );
    }

    /**
     * Строка инвентаря кастера.
     *
     * @param array<string, mixed> $choicesDocument Выборы.
     * @param int $inventoryId Id.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws GameInvalidException Если строки нет.
     */
    private function row(array $choicesDocument, int $inventoryId): array
    {
        $inventory = $choicesDocument['inventory'] ?? null;
        if (!is_array($inventory)) {
            throw new GameInvalidException('Game spell instrument is unknown');
        }

        foreach ($inventory as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = $row['id'] ?? null;
            if (is_int($id) && $id === $inventoryId) {
                return $row;
            }
        }

        throw new GameInvalidException('Game spell instrument is unknown');
    }

    /**
     * Коды модификаторов строки.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return array<int, string> Коды.
     */
    private function modifiers(array $row): array
    {
        $modifiers = $row['modifiers'] ?? null;
        if (!is_array($modifiers)) {
            return [];
        }

        $codes = [];
        foreach ($modifiers as $code) {
            if (is_string($code) && $code !== '') {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * Способности выборов в плоском виде.
     *
     * @param CharacterChoices $model Выборы.
     *
     * @return array<int, array{ruleCode: string, level: int}> Способности.
     */
    private function abilities(CharacterChoices $model): array
    {
        $rows = [];
        foreach ($model->getAbilities() as $ability) {
            $rows[] = $this->ability($ability);
        }

        return $rows;
    }

    /**
     * Одна способность.
     *
     * @param CharacterAbilityChoice $ability Способность.
     *
     * @return array{ruleCode: string, level: int} Строка.
     */
    private function ability(CharacterAbilityChoice $ability): array
    {
        return ['ruleCode' => $ability->getRuleCode(), 'level' => $ability->getLevel()];
    }
}
