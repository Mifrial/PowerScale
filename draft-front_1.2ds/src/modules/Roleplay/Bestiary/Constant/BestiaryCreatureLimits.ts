import type { CharacterCreationConfig } from '@/modules/Roleplay/Character/Dto/Editor/CharacterCreationConfig';

/** Ограничения создания у существа отсутствуют — как у свободного листа NPC. */
export const BESTIARY_CREATURE_LIMITS: CharacterCreationConfig = {
  osTotal: null,
  orTotal: null,
  moneyBudget: null,
};
