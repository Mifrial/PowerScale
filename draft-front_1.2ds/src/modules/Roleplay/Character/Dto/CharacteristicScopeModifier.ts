import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';

/**
 * Scoped-дельта характеристики: как `AdvantageModifier`, но адресует операнд
 * формулы. Применяется к характеристике проверки до расчёта кубов.
 */
export interface CharacteristicScopeModifier extends AdvantageModifier {
  target_code: string;
}
