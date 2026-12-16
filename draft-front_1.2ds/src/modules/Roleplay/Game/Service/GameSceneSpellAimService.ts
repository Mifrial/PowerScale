import { reactive } from 'vue';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameSceneSpellAimState } from '@/modules/Roleplay/Game/Dto/Spell/GameSceneSpellAimState';
import type { SceneSpellAreaPreview } from '@/modules/Roleplay/Game/Dto/Spell/SceneSpellAreaPreview';
import { SceneConeService } from '@/modules/Roleplay/Game/Service/SceneConeService';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';

/**
 * Сессионный мост прицеливания конуса между диалогом каста и сценой.
 *
 * Диалог открывает режим и даёт расчёт предпросмотра по направлению, сцена
 * передаёт точку под курсором. Состояние реактивное: цели и силуэт читают обе
 * стороны без дублирования геометрии.
 */
export class GameSceneSpellAimService {
  readonly state = reactive<GameSceneSpellAimState>({
    active: false,
    casterKey: null,
    preview: null,
    locked: false,
    castToken: 0,
  });

  private readonly cone = new SceneConeService();

  private resolver: ((direction: number) => SceneSpellAreaPreview | null) | null = null;

  private lastRequested: number | null = null;

  /**
   * Включает прицеливание для кастера.
   *
   * @param casterKey Кастер.
   * @param initialPreview Начальный предпросмотр по взгляду.
   * @param resolver Расчёт предпросмотра по абсолютному направлению.
   */
  open(
    casterKey: CombatEntityKey,
    initialPreview: SceneSpellAreaPreview,
    resolver: (direction: number) => SceneSpellAreaPreview | null,
  ): void {
    this.state.active = true;
    this.state.casterKey = casterKey;
    this.state.preview = initialPreview;
    this.state.locked = false;
    this.resolver = resolver;
    this.lastRequested = initialPreview.direction;
  }

  /**
   * Ведёт ось конуса за курсором, пока направление не зафиксировано.
   *
   * @param point Точка поля.
   * @param boardId Поле точки.
   */
  hoverAt(point: ScenePoint, boardId: number): void {
    if (this.state.locked) {
      return;
    }
    this.aimAtPoint(point, boardId);
  }

  /**
   * Ставит ось конуса одиночным кликом и фиксирует направление.
   *
   * @param point Точка поля.
   * @param boardId Поле точки.
   */
  lockAt(point: ScenePoint, boardId: number): void {
    if (!this.aimAtPoint(point, boardId)) {
      return;
    }
    if (this.state.active) {
      this.state.locked = true;
    }
  }

  /** Просит диалог каста сотворить заклинание по текущему направлению. */
  requestCast(): void {
    if (this.state.active) {
      this.state.castToken += 1;
    }
  }

  /** Пересчитывает предпросмотр после изменения сцены. */
  refresh(): void {
    if (!this.state.active || this.resolver === null) {
      return;
    }
    const direction = this.state.preview?.direction ?? 0;
    const next = this.resolver(direction);
    if (next === null) {
      this.close();

      return;
    }
    this.state.preview = next;
    this.lastRequested = next.direction;
  }

  /** Выключает прицеливание: диалог возвращается к обычному виду. */
  close(): void {
    this.state.active = false;
    this.state.casterKey = null;
    this.state.preview = null;
    this.state.locked = false;
    this.resolver = null;
    this.lastRequested = null;
  }

  /** Направляет ось на точку поля; false — точка непригодна или режим выключен. */
  private aimAtPoint(point: ScenePoint, boardId: number): boolean {
    const preview = this.state.preview;
    if (!this.state.active || preview === null || preview.reason !== null || preview.apex === null) {
      return false;
    }
    if (preview.boardId !== boardId) {
      return false;
    }
    if (Math.hypot(point[0] - preview.apex[0], point[1] - preview.apex[1]) < 0.001) {
      return false;
    }
    this.applyDirection(this.cone.bearing(preview.apex, point));

    return true;
  }

  /** Меняет направление и пересчитывает цели, пропуская повтор целого угла. */
  private applyDirection(direction: number): void {
    if (this.resolver === null) {
      return;
    }
    const preview = this.state.preview;
    const requested = this.cone.normalizeDirection(direction);
    const clamped =
      preview === null ? requested : this.cone.clampDirection(preview.facing, requested, preview.maxDeflection);
    if (this.lastRequested === clamped) {
      return;
    }
    this.lastRequested = clamped;
    const next = this.resolver(clamped);
    if (next === null) {
      this.close();

      return;
    }
    this.state.preview = next;
    this.lastRequested = next.direction;
  }
}
