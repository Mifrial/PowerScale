import type { AbilityType } from '@/modules/Roleplay/Rule/Enum/Ability/AbilityType';
import type { AbilitySpecDraft } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecDraft';

/** Манифест: какие типоспецифичные поля валидны для каждого типа. */
export const ABILITY_SPEC_FIELDS: Record<AbilityType, readonly (keyof AbilitySpecDraft)[]> = {
  trait: ['action_effects'],
  feature: ['action_effects'],
  skill: ['action_effects', 'lift_parent_max_weapons'],
  action: [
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
  process: ['process'],
  spell: [
    'action_components',
    'action_effects',
    'attack_mode',
    'max_targets',
    'wide_target_check_advantage',
    'spell',
    'operations',
    'vfx',
  ],
  group: ['selectLimit'],
};
