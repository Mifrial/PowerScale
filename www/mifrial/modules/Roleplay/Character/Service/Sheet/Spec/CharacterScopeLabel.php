<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet\Spec;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Rule\Dto\Spec\DamageTypeSpec;

/**
 * Человекочитаемая подпись scope модификатора.
 *
 * Коды типов урона дают родительный падеж из карточки типа («яда 1 типа»),
 * группы — общий родительный падеж класса («отравления»).
 */
final class CharacterScopeLabel
{
    /**
     * Подписи групп типов урона.
     */
    private const DAMAGE_GROUPS = [
        'poison' => 'отравления',
    ];

    /**
     * Подпись damage-scope.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<int, string> $codes Коды типов урона.
     * @param array<int, string> $groups Группы типов урона.
     *
     * @return string Подпись или пустая строка.
     */
    public static function damage(CharacterRuleSlice $slice, array $codes, array $groups): string
    {
        $parts = [];
        foreach ($codes as $code) {
            if ($code === '') {
                continue;
            }

            $spec = $slice->findLive($code)?->getSpec();
            $parts[] = $spec instanceof DamageTypeSpec
                ? 'против ' . $spec->getGenitive()
                : 'против урона «' . $code . '»';
        }

        foreach ($groups as $group) {
            if ($group === '') {
                continue;
            }

            $parts[] = 'против ' . (self::DAMAGE_GROUPS[$group] ?? 'группы «' . $group . '»');
        }

        return implode(', ', array_values(array_unique($parts)));
    }
}
