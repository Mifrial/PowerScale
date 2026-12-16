import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { SceneSpellAreaPreview } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaPreview';

/** Состояние прицеливания конуса на сцене. */
export interface GameSceneSpellAimState {
  /** Режим прицеливания включён. */
  active: boolean;
  /** Кастер, для которого ведётся прицеливание. */
  casterKey: CombatEntityKey | null;
  /** Текущий предпросмотр конуса и его цели. */
  preview: SceneSpellAreaPreview | null;
  /** Направление зафиксировано одиночным кликом и не следует за курсором. */
  locked: boolean;
  /** Счётчик запросов сотворить из карты; двойной клик увеличивает его. */
  castToken: number;
}
