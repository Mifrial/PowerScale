<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterItemRecorded;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\Item\ItemStorage;

/**
 * Рантайм предметов-хранилищ в листе: `sheet.items`.
 *
 * Ключ — `inventory:<id>` строки инвентаря. Предельная мощь и Объём — из
 * эффективного предмета, занятый Объём считается по записям, мана живёт только
 * в листе: сборка её не знает и не переписывает. Предмет с `mana_capacity`
 * даёт строку и без блока хранилища.
 */
final class CharacterSheetItems
{
    /**
     * Характеристика, дающая предельную мощь строке ёмкости.
     */
    private const POWER_CHARACTERISTIC = 'magic-power';

    private readonly CharacterItemRecorded $recorded;

    private readonly CharacterEffectiveItems $effective;

    /**
     * Создаёт расчёт.
     *
     * @param CharacterEffectiveItems|null $effective Резолвер предметов.
     *
     * @return void
     */
    public function __construct(?CharacterEffectiveItems $effective = null)
    {
        $this->recorded = new CharacterItemRecorded();
        $this->effective = $effective ?? new CharacterEffectiveItems();
    }

    /**
     * Дописывает строки хранилищ в лист.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $choices Документ choices.
     *
     * @return array<string, mixed> Лист.
     */
    public function apply(
        CharacterRuleSlice $slice,
        array $sheet,
        array $choices,
    ): array {
        $items = $this->items($slice, $sheet, $choices, is_array($sheet['items'] ?? null) ? $sheet['items'] : []);
        if ($items === []) {
            unset($sheet['items']);

            return $sheet;
        }

        $sheet['items'] = $items;

        return $sheet;
    }

    /**
     * Строки хранилищ и ёмкостей.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $choices Документ choices.
     * @param array<string, mixed> $previous Предыдущий `sheet.items`.
     *
     * @return array<string, array<string, mixed>> Ключ → строка.
     */
    private function items(CharacterRuleSlice $slice, array $sheet, array $choices, array $previous): array
    {
        $abilities = $this->abilities($choices, $sheet);
        $raceCode = is_string($choices['raceCode'] ?? null) ? $choices['raceCode'] : null;
        $items = [];
        foreach (is_array($choices['inventory'] ?? null) ? $choices['inventory'] : [] as $row) {
            if (!is_array($row)) {
                continue;
            }

            $id = $row['id'] ?? null;
            $ruleCode = $row['ruleCode'] ?? null;
            if (!is_int($id) || $id <= 0 || !is_string($ruleCode) || $ruleCode === '') {
                continue;
            }

            $spec = $this->effective->forItem(
                $slice,
                $raceCode,
                $abilities,
                $ruleCode,
                $this->modifierCodes($row['modifiers'] ?? null),
            );
            if ($spec === null) {
                continue;
            }

            $storage = $spec->getStorage();
            $key = 'inventory:' . $id;
            if ($storage !== null) {
                $item = $this->storageRow($slice, $spec, $storage, $row, $previous[$key] ?? null, $key);
                if ($item !== null) {
                    $items[$key] = $item;
                }

                continue;
            }

            if ($spec->getManaCapacity() <= 0) {
                continue;
            }

            $items[$key] = $this->capacityRow($sheet, $spec, $ruleCode, $id, $previous[$key] ?? null);
        }

        return $items;
    }

    /**
     * Строка предмета с блоком хранилища.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param ItemSpec $spec Эффективный предмет.
     * @param ItemStorage $storage Блок.
     * @param array<string, mixed> $row Строка инвентаря.
     * @param mixed $previous Предыдущая строка листа.
     * @param string $key Ключ.
     *
     * @return array<string, mixed>|null Строка или null.
     */
    private function storageRow(
        CharacterRuleSlice $slice,
        ItemSpec $spec,
        ItemStorage $storage,
        array $row,
        mixed $previous,
        string $key,
    ): ?array {
        $power = $this->powerOf($row, $storage);
        $volume = $this->volumeOf($row, $storage);
        if ($power === null || $volume === null) {
            return null;
        }

        $occupied = $this->recorded->occupied(
            $slice,
            $this->payloadOf($row)[$storage->getRecordedParameter()] ?? [],
        )['volume'];
        $limit = $this->recorded->manaLimit($volume, $occupied);

        return [
            'ruleCode' => $this->ruleCode($row),
            'inventoryId' => $this->inventoryId($key),
            'maxPower' => ['base' => $power[0], 'size' => $power[1]],
            'volume' => $volume,
            'occupied' => $occupied,
            'mana' => $this->manaOf($previous, $limit),
            'manaMax' => $limit,
        ];
    }

    /**
     * Строка предмета только с ёмкостью маны.
     *
     * @param array<string, mixed> $sheet Лист.
     * @param ItemSpec $spec Эффективный предмет.
     * @param string $ruleCode Код предмета.
     * @param int $inventoryId Id строки.
     * @param mixed $previous Предыдущая строка листа.
     *
     * @return array<string, mixed> Строка.
     */
    private function capacityRow(
        array $sheet,
        ItemSpec $spec,
        string $ruleCode,
        int $inventoryId,
        mixed $previous,
    ): array {
        $capacity = $spec->getManaCapacity();
        $power = $this->powerCharacteristic($sheet);

        return [
            'ruleCode' => $ruleCode,
            'inventoryId' => $inventoryId,
            'maxPower' => ['base' => $power[0], 'size' => $power[1]],
            'volume' => $capacity,
            'occupied' => 0,
            'mana' => $this->manaOf($previous, $capacity),
            'manaMax' => $capacity,
        ];
    }

    /**
     * Текущая мана: сохранённая в листе, иначе полная.
     *
     * @param mixed $row Предыдущая строка.
     * @param int $limit Лимит маны.
     *
     * @return int Мана.
     */
    private function manaOf(mixed $row, int $limit): int
    {
        $mana = is_array($row) ? ($row['mana'] ?? null) : null;
        if (!is_int($mana)) {
            return $limit;
        }

        return max(0, min($mana, $limit));
    }

    /**
     * Предельная мощь строки ёмкости — текущая `magic-power`.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array{0: int, 1: int} База и размер.
     */
    private function powerCharacteristic(array $sheet): array
    {
        foreach (is_array($sheet['characteristics'] ?? null) ? $sheet['characteristics'] : [] as $row) {
            if (!is_array($row) || ($row['characteristicCode'] ?? null) !== self::POWER_CHARACTERISTIC) {
                continue;
            }

            $value = $row['value'] ?? null;
            $base = is_array($value) ? ($value['base'] ?? null) : null;
            $size = is_array($value) ? ($value['size'] ?? null) : null;
            if (is_int($base) && is_int($size)) {
                return [$base, $size];
            }
        }

        return [0, 0];
    }

    /**
     * Коды модификаторов строки.
     *
     * @param mixed $value Поле строки.
     *
     * @return array<int, string> Коды.
     */
    private function modifierCodes(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, static fn (mixed $code): bool => is_string($code) && $code !== ''));
    }

    /**
     * Способности выборов в плоском виде с учётом действующих уровней листа.
     *
     * @param array<string, mixed> $choices Выборы.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, array{ruleCode: string, level: int}> Способности.
     */
    private function abilities(array $choices, array $sheet): array
    {
        $levels = is_array($sheet['abilityLevels'] ?? null) ? $sheet['abilityLevels'] : [];
        $rows = [];
        foreach (is_array($choices['abilities'] ?? null) ? $choices['abilities'] : [] as $ability) {
            if (!is_array($ability) || !is_string($ability['ruleCode'] ?? null)) {
                continue;
            }

            $code = $ability['ruleCode'];
            $level = $levels[$code] ?? ($ability['level'] ?? 0);
            $rows[] = [
                'ruleCode' => $code,
                'level' => is_int($level) ? $level : 0,
            ];
        }

        return $rows;
    }

    /**
     * Код предмета строки.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return string Код.
     */
    private function ruleCode(array $row): string
    {
        return is_string($row['ruleCode'] ?? null) ? $row['ruleCode'] : '';
    }

    /**
     * Id строки из ключа.
     *
     * @param string $key Ключ.
     *
     * @return int Id.
     */
    private function inventoryId(string $key): int
    {
        return (int) substr($key, strlen('inventory:'));
    }

    /**
     * Предельная мощь строки.
     *
     * @param array<string, mixed> $row Строка инвентаря.
     * @param ItemStorage $storage Блок.
     *
     * @return array{0: int, 1: int}|null База и размер или null.
     */
    private function powerOf(array $row, ItemStorage $storage): ?array
    {
        $parameters = is_array($row['parameters'] ?? null) ? $row['parameters'] : [];
        $value = $parameters[$storage->getPowerParameter()] ?? null;
        if (!is_array($value)) {
            return null;
        }

        $base = $value['base'] ?? null;
        $size = $value['size'] ?? null;

        return is_int($base) && is_int($size) ? [$base, $size] : null;
    }

    /**
     * Объём строки.
     *
     * @param array<string, mixed> $row Строка инвентаря.
     * @param ItemStorage $storage Блок.
     *
     * @return int|null Объём или null.
     */
    private function volumeOf(array $row, ItemStorage $storage): ?int
    {
        $value = $this->payloadOf($row)[$storage->getVolumeParameter()] ?? null;

        return is_int($value) ? $value : null;
    }

    /**
     * Payload строки.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return array<string, mixed> Payload.
     */
    private function payloadOf(array $row): array
    {
        return is_array($row['payload'] ?? null) ? $row['payload'] : [];
    }
}
