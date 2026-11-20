import type { AbilitySpecBase } from '@/modules/Roleplay/Rule/Dto/Ability/AbilitySpecBase';
import type { AbilityType } from '@/modules/Roleplay/Rule/Enum/Ability/AbilityType';
import type { ActionComponent } from '@/modules/Roleplay/Rule/Dto/Ability/ActionComponent';
import type { ProcessSpec } from '@/modules/Roleplay/Rule/Dto/Ability/ProcessSpec';
import type { SpellSpec } from '@/modules/Roleplay/Rule/Dto/Ability/SpellSpec';
import type { ActionOperation } from '@/modules/Roleplay/Rule/Dto/Ability/ActionOperation';
import type { ReactionSpec } from '@/modules/Roleplay/Rule/Dto/Ability/ReactionSpec';
import type { SupportSpec } from '@/modules/Roleplay/Rule/Dto/Ability/SupportSpec';

/** Черновой слой редактора: type опционален, типоспецифичные поля могут «висеть» при смене типа. */
export interface AbilitySpecDraft extends AbilitySpecBase {
  type?: AbilityType;
  action_components: ActionComponent[];
  operations?: ActionOperation[];
  attack_mode?: 'single' | 'wide';
  max_targets?: number;
  wide_target_check_advantage?: number;
  /** Узел реакции доступен действию. */
  reaction?: ReactionSpec;
  /** Узел поддержки доступен действию. */
  support?: SupportSpec;
  process?: ProcessSpec;
  spell?: SpellSpec;
  /** Сколько способностей можно выбрать в группе (только для type 'group'). */
  selectLimit?: number;
}
