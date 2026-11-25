<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterDamageScopes;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Делит повреждение на стойкость и собирает putDamageSplit.
 */
final class GameStrikeSplits
{
    /**
     * Одна операция остатка и частного. Лист не пишет.
     *
     * @param CharacterRuleSlice $slice Срез ревизии игры.
     * @param FormulaContext $context Контекст характеристик.
     * @param DimensionalNumber $injury Повреждение.
     * @param string|null $damageTypeCode Тип урона или null.
     * @param array<string, mixed>|null $sheet Лист цели или null.
     *
     * @return array{kind: string, remainder: array{base: int, size: int}, quotient: int} Операция.
     *
     * @throws GameInvalidException Если карточки нет, их две, значения нет или деление отвергнуто.
     */
    public function operation(
        CharacterRuleSlice $slice,
        FormulaContext $context,
        DimensionalNumber $injury,
        ?string $damageTypeCode = null,
        ?array $sheet = null,
    ): array {
        $endurance = $this->endurance($slice, $context, $damageTypeCode, $sheet);
        try {
            $split = $injury->divide($endurance);
        } catch (RuleInvalidException $exception) {
            throw new GameInvalidException('Game strike endurance is invalid', $exception);
        }

        $remainder = $split->getRemainder();

        return [
            'kind' => 'putDamageSplit',
            'remainder' => ['base' => $remainder->getBase(), 'size' => $remainder->getSize()],
            'quotient' => $split->getQuotient(),
        ];
    }

    /**
     * Пара единственной живой стойкости.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param FormulaContext $context Контекст.
     * @param string|null $damageTypeCode Тип урона или null.
     * @param array<string, mixed>|null $sheet Лист или null.
     *
     * @return DimensionalNumber Стойкость.
     *
     * @throws GameInvalidException Если карточки нет, их две или значения нет.
     */
    private function endurance(
        CharacterRuleSlice $slice,
        FormulaContext $context,
        ?string $damageTypeCode,
        ?array $sheet,
    ): DimensionalNumber {
        $code = GameStrikeCharacteristicCodes::enduranceCode($slice);
        $value = $context->findCharacteristic($code);
        if ($value === null) {
            throw new GameInvalidException('Game strike endurance is invalid');
        }

        if (!$value instanceof CharacteristicNumber || $sheet === null || $damageTypeCode === null) {
            return $value;
        }

        $delta = CharacterDamageScopes::delta($slice, $sheet, $code, $damageTypeCode);

        return $delta === 0 ? $value : $value->modify($delta);
    }
}
