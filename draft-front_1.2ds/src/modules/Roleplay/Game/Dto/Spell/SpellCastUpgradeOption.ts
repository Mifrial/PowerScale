import type { NormalizedSpellUpgrade } from '@/modules/Roleplay/Rule/init';

/** Применимый к этому касту `spell_upgrade`. */
export interface SpellCastUpgradeOption {
  ruleCode: string;
  name: string;
  upgrade: NormalizedSpellUpgrade;
}
