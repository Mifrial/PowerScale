import { GAME_STRIKE_CONTACT_BAND } from '@/modules/Roleplay/Game/Constant/Strike/GAME_STRIKE_CONTACT_BAND';
import { SceneUnits } from '@/modules/Roleplay/Scene/init';

/**
 * Метрика дистанции удара по краю с контактной зоной.
 *
 * Отдельно от геометрии сцены: тем же правилом пользуются расчёт удара и
 * подсказки дистанции у маркера движения.
 */
export class GameSceneStrikeMetricService {
  private readonly units = new SceneUnits();

  /** Контактная зона в единицах сцены. */
  getBandUnits(resolution: number): number {
    return Math.max(1, this.units.fromIpari(GAME_STRIKE_CONTACT_BAND, resolution));
  }

  /** Единицы дистанции: край ближе контактной зоны — ноль. */
  getUnits(edge: number, resolution: number): number {
    const units = Math.round(edge);

    return units < this.getBandUnits(resolution) ? 0 : units;
  }
}
