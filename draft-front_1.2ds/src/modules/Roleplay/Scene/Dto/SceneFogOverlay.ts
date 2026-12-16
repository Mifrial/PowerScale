import type { SceneFogBoard } from '@/modules/Roleplay/Scene/Dto/SceneFogBoard';
import type { SceneFogMemory } from '@/modules/Roleplay/Scene/Dto/SceneFogMemory';

/** Геометрия тумана войны для рендерера: маски полей и метки воспоминаний. */
export interface SceneFogOverlay {
  boards: SceneFogBoard[];
  memories: SceneFogMemory[];
}
