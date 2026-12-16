<?php

declare(strict_types=1);

namespace Mifrial\Cards\Card\Service;

use Mifrial\Cards\Card\Constant\RuleSetManifestSchema;
use Mifrial\Cards\Card\Dto\ManifestField;
use Mifrial\Cards\Card\Dto\ManifestLayoutBlock;
use Mifrial\Cards\Card\Enum\CardLayoutBlock;
use Mifrial\Cards\Card\Exception\RuleSetManifestInvalidException;

/**
 * Проверяет раскладку блоков типа карты и привязку полей.
 */
final class ManifestLayoutValidator
{
    /**
     * Проверяет layout и покрытие всех полей типа.
     *
     * @param mixed $raw Сырое значение layout.
     * @param array<string, ManifestField> $fieldsByCode Поля типа по коду.
     * @param string $label Путь для сообщения.
     *
     * @return array<int, ManifestLayoutBlock> Блоки.
     *
     * @throws RuleSetManifestInvalidException Если раскладка неверна.
     */
    public function validateLayout(mixed $raw, array $fieldsByCode, string $label): array
    {
        $rawBlocks = ManifestPayload::requireList(
            $raw,
            $label,
            1,
            RuleSetManifestSchema::MAX_BLOCKS_PER_TYPE,
        );
        $blocks = [];
        $seenBlocks = [];
        $usedFields = [];
        foreach ($rawBlocks as $index => $rawBlock) {
            $blocks[] = $this->validateBlock(
                $rawBlock,
                $fieldsByCode,
                $usedFields,
                $seenBlocks,
                $label . '[' . $index . ']',
                $label,
            );
        }

        if (count($usedFields) !== count($fieldsByCode)) {
            throw new RuleSetManifestInvalidException($label . ' must place every field exactly once');
        }

        return $blocks;
    }

    /**
     * Проверяет заголовок блока и собирает его поля.
     *
     * @param mixed $rawBlock Сырой блок.
     * @param array<string, ManifestField> $fieldsByCode Поля типа.
     * @param array<string, true> $usedFields Уже размещённые поля.
     * @param array<string, true> $seenBlocks Уже встреченные виды блоков.
     * @param string $blockLabel Путь блока.
     * @param string $label Путь списка.
     *
     * @return ManifestLayoutBlock Блок.
     *
     * @throws RuleSetManifestInvalidException Если заголовок или поля неверны.
     */
    private function validateBlock(
        mixed $rawBlock,
        array $fieldsByCode,
        array &$usedFields,
        array &$seenBlocks,
        string $blockLabel,
        string $label,
    ): ManifestLayoutBlock {
        $map = ManifestPayload::requireMap($rawBlock, $blockLabel);
        ManifestPayload::assertExactKeys(
            $map,
            RuleSetManifestSchema::LAYOUT_BLOCK_KEYS,
            RuleSetManifestSchema::LAYOUT_BLOCK_KEYS,
            $blockLabel,
        );
        $blockValue = ManifestPayload::requireEnum(
            $map,
            'block',
            RuleSetManifestSchema::LAYOUT_BLOCKS,
            $blockLabel,
        );
        if (isset($seenBlocks[$blockValue])) {
            throw new RuleSetManifestInvalidException($label . ' has duplicate block: ' . $blockValue);
        }

        $seenBlocks[$blockValue] = true;

        return $this->buildBlock($blockValue, $map['fields'], $fieldsByCode, $usedFields, $blockLabel);
    }

    /**
     * Собирает блок после проверки его полей.
     *
     * @param string $blockValue Вид блока.
     * @param mixed $rawFields Сырой список полей блока.
     * @param array<string, ManifestField> $fieldsByCode Поля типа.
     * @param array<string, true> $usedFields Уже размещённые поля.
     * @param string $label Путь.
     *
     * @return ManifestLayoutBlock Блок.
     *
     * @throws RuleSetManifestInvalidException Если поля блока неверны.
     */
    private function buildBlock(
        string $blockValue,
        mixed $rawFields,
        array $fieldsByCode,
        array &$usedFields,
        string $label,
    ): ManifestLayoutBlock {
        $fieldCodes = ManifestPayload::requireList(
            $rawFields,
            $label . '.fields',
            0,
            RuleSetManifestSchema::MAX_FIELDS_PER_TYPE,
        );
        if ($fieldCodes === [] && !in_array($blockValue, RuleSetManifestSchema::BLOCKS_ALLOWING_EMPTY_FIELDS, true)) {
            throw new RuleSetManifestInvalidException($label . ' block cannot be empty');
        }

        foreach ($fieldCodes as $fieldCode) {
            $this->useField($blockValue, $fieldCode, $fieldsByCode, $usedFields, $label);
        }

        return new ManifestLayoutBlock(CardLayoutBlock::from($blockValue), $fieldCodes);
    }

    /**
     * Проверяет ссылку блока на поле и отмечает его использованным.
     *
     * @param string $blockValue Вид блока.
     * @param mixed $fieldCode Код поля.
     * @param array<string, ManifestField> $fieldsByCode Поля типа.
     * @param array<string, true> $usedFields Уже размещённые поля.
     * @param string $label Путь.
     *
     * @return void
     *
     * @throws RuleSetManifestInvalidException Если ссылка неверна.
     */
    private function useField(
        string $blockValue,
        mixed $fieldCode,
        array $fieldsByCode,
        array &$usedFields,
        string $label,
    ): void {
        if (!is_string($fieldCode) || !isset($fieldsByCode[$fieldCode])) {
            throw new RuleSetManifestInvalidException($label . ' references unknown field');
        }

        if (isset($usedFields[$fieldCode])) {
            throw new RuleSetManifestInvalidException($label . ' places field more than once: ' . $fieldCode);
        }

        $allowedTypes = RuleSetManifestSchema::BLOCK_FIELD_TYPES[$blockValue] ?? [];
        if (!in_array($fieldsByCode[$fieldCode]->getType()->value, $allowedTypes, true)) {
            throw new RuleSetManifestInvalidException($label . ' has incompatible field type: ' . $fieldCode);
        }

        $usedFields[$fieldCode] = true;
    }
}
