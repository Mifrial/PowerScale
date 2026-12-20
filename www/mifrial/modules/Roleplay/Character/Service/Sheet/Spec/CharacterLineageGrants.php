<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterDonorGrant;
use Mifrial\Roleplay\Character\Dto\CharacterLineageAccess;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\LineageAccessGrant;
use Mifrial\Roleplay\Rule\Dto\Spec\Ability\LineageModifyGrant;

/**
 * Резолвер доступа к кодам родословной и правок её параметров из грантов.
 */
final class CharacterLineageGrants
{
    /**
     * Сводит гранты `lineage_access` и `lineage_modify`.
     *
     * Коды доступа объединяются; коды правки добавляются к ним. Без гранта
     * доступа `codes` равен null — доступен весь каталог. Значения `x/n/t`
     * заданных правок заменяют предыдущие: побеждает последняя непустая.
     * Относительные `x_add` суммируются, `n_factor` перемножаются.
     *
     * @param array<int, CharacterDonorGrant> $grants Гранты способностей.
     *
     * @return CharacterLineageAccess Доступ и правки.
     */
    public function resolve(array $grants): CharacterLineageAccess
    {
        $codes = null;
        $modifyCodes = [];
        $x = null;
        $n = null;
        $t = null;
        $xAdd = null;
        $nFactor = null;
        foreach ($grants as $donorGrant) {
            $grant = $donorGrant->getGrant();
            if ($grant instanceof LineageAccessGrant) {
                $codes = $this->merge($codes ?? [], $grant->getCodes());
                continue;
            }

            if (!$grant instanceof LineageModifyGrant) {
                continue;
            }

            $x = $grant->getX() ?? $x;
            $n = $grant->getN() ?? $n;
            $t = $grant->getT() ?? $t;
            if ($grant->getXAdd() !== null) {
                $xAdd = ($xAdd ?? 0) + $grant->getXAdd();
            }

            if ($grant->getNFactor() !== null) {
                $nFactor = ($nFactor ?? 1) * $grant->getNFactor();
            }

            $modifyCodes = $this->merge($modifyCodes, $grant->getCodes());
        }

        if ($codes !== null) {
            $codes = $this->merge($codes, $modifyCodes);
        }

        return new CharacterLineageAccess($codes, $x, $n, $t, $xAdd, $nFactor);
    }

    /**
     * Накладывает правки `x/n/t`, затем относительные `x_add`/`n_factor`.
     *
     * @param array<string, int> $parameters Параметры из ссылки расы и дефолтов.
     * @param CharacterLineageAccess $access Доступ и правки.
     *
     * @return array<string, int> Параметры с правками.
     */
    public function apply(array $parameters, CharacterLineageAccess $access): array
    {
        $overrides = ['x' => $access->getX(), 'n' => $access->getN(), 't' => $access->getT()];
        foreach ($overrides as $code => $value) {
            if ($value !== null) {
                $parameters[$code] = $value;
            }
        }

        $xAdd = $access->getXAdd();
        if ($xAdd !== null) {
            $parameters['x'] = ($parameters['x'] ?? 0) + $xAdd;
        }

        $nFactor = $access->getNFactor();
        if ($nFactor !== null) {
            $parameters['n'] = max(1, ($parameters['n'] ?? 1) * $nFactor);
        }

        return $parameters;
    }

    /**
     * Объединяет коды без повторов, сохраняя порядок.
     *
     * @param array<int, string> $codes Текущие коды.
     * @param array<int, string> $extra Добавляемые коды.
     *
     * @return array<int, string> Объединение.
     */
    private function merge(array $codes, array $extra): array
    {
        $merged = [];
        foreach (array_merge($codes, $extra) as $code) {
            if ($code !== '' && !in_array($code, $merged, true)) {
                $merged[] = $code;
            }
        }

        return $merged;
    }
}
