import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

export type Requirement =
  | { type: 'has_ability'; ability_code: string; min_level?: number }
  | { type: 'has_ability_keyword'; keyword_code: string; min_count: number; exclude_keyword_codes?: string[] }
  | { type: 'has_keyword'; keyword_code: string }
  | { type: 'state_absent'; state_code: string }
  | { type: 'has_knowledge'; field_code: string; min_level?: number }
  | { type: 'min_weapon_mastery'; keyword_code: string; min_level: number }
  | { type: 'min_weapon_mastery_value'; keyword_code: string; min: DimensionalNumberValue }
  | { type: 'characteristic_value'; characteristic_code: string; min: DimensionalNumberValue }
  | { type: 'resource_limit'; resource_code: string; min?: DimensionalNumberValue | number }
  | { type: 'has_magic_path'; path_code: string }
  | { type: 'magic_path_experience'; path_code: string; min: number }
  | { type: 'keyword_experience'; keyword_codes: string[]; min: number }
  | {
      type: 'current_speed';
      axis: 'horizontal' | 'vertical';
      direction: 'front' | 'flank' | 'rear' | 'up' | 'down';
      min_steps_per_action_point: number;
    }
  | { type: 'and'; children: Requirement[] }
  | { type: 'or'; children: Requirement[] };
