<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Value;

/**
 * Манифест полей спеки способности, общий для PHP и фронта.
 *
 * Сгенерирован из config/ability-spec-manifest.json; правки вносите в источник.
 */
final class AbilitySpecManifest
{
    /**
     * Возвращает общие ключи.
     *
     * @return array<string|int, mixed> Манифест.
     */
    public function shared(): array
    {
        return [
            'type',
            'zones',
            'granted_budget',
            'requirements',
            'grants',
            'action_effects',
            'hit_resolution',
            'attack_mode',
            'min_total_action_cost',
            'strike_count',
            'distinct_weapons',
            'same_weapon',
            'min_weapons',
            'max_weapons',
            'lift_parent_max_weapons',
            'push',
            'max_targets',
            'wide_target_check_advantage',
            'parent_ability_code',
            'closes_parent_process',
            'spell_upgrade',
            'spell_saturation',
            'next_cast_difficulty',
            'spell_touch',
            'spell_source_power',
            'combat_action',
            'dodge_efficiency',
            'dodge_ranged_penalty',
            'dodge_soak',
            'peak_concentration',
            'will_focus',
            'long_tension',
            'cover_ally',
            'known_attack_defense',
            'strike_upgrade',
            'strike_maneuver',
            'maneuver_boost',
            'maneuver',
            'token_spend',
            'weapon_item_code',
            'parameters',
            'group_code',
            'multiple',
            'domain_ref',
            'study',
            'knowledge_template_field',
            'parent_knowledge_field',
            'aggregate',
            'derived_level',
            'movement_step_size_delta',
            'base_size_delta',
            'operations',
            'vfx',
        ];
    }

    /**
     * Возвращает ключи по типам.
     *
     * @return array<string|int, mixed> Манифест.
     */
    public function byType(): array
    {
        return [
            'trait' => [
                'action_effects',
            ],
            'feature' => [
                'action_effects',
            ],
            'skill' => [
                'action_effects',
                'lift_parent_max_weapons',
            ],
            'action' => [
                'action_components',
                'action_effects',
                'attack_mode',
                'max_targets',
                'wide_target_check_advantage',
                'push',
                'min_total_action_cost',
                'strike_count',
                'distinct_weapons',
                'same_weapon',
                'min_weapons',
                'max_weapons',
                'operations',
                'reaction',
                'support',
                'concomitant',
                'vfx',
            ],
            'process' => [
                'process',
            ],
            'spell' => [
                'action_components',
                'action_effects',
                'attack_mode',
                'max_targets',
                'wide_target_check_advantage',
                'spell',
                'operations',
                'vfx',
            ],
            'group' => [
                'selectLimit',
            ],
        ];
    }
}
