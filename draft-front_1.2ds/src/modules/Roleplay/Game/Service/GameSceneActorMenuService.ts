import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';

/** Пункт меню действий над фигурой сцены. */
export type GameSceneActorMenuCode = 'select' | 'turn' | 'card' | 'attack' | 'spell' | 'check';

export interface GameSceneActorMenuItem {
  code: GameSceneActorMenuCode;
  title: string;
  icon: string;
}

/**
 * Условия состава меню.
 *
 * Сервис не знает ни о правах пользователя, ни о правилах: всё, что требует
 * доступа или данных боя, решает вызывающий и передаёт готовыми флагами.
 */
export interface GameSceneActorMenuContext {
  /** Фигурой можно управлять и она ещё не выбрана. */
  canSelect: boolean;
  /** Есть доступ к боевой карточке цели. */
  canOpenCard: boolean;
  /** Действующее лицо: активный собеседник, ходящий или выбранный. */
  actingKey: CombatEntityKey | null;
  /** Фигура под кликом в терминах боя; null — у неё нет адреса боя. */
  targetKey: CombatEntityKey | null;
  /** Есть хотя бы одна запускаемая проверка с совместным режимом. */
  canPairwiseCheck: boolean;
  /** Есть хотя бы одна запускаемая проверка с одиночным режимом. */
  canSoloCheck: boolean;
  /** Фигуру можно повернуть на месте: есть карточка и нет маршрута. */
  canTurn: boolean;
  /** У действующего лица есть заклинание на выбранный тип цели. */
  canCastSpell: boolean;
}

/**
 * Состав меню действий по фигуре.
 *
 * Порядок фиксирован: сначала управление, затем карточка и боевые действия.
 * Пустой список означает, что меню открывать не нужно.
 */
export class GameSceneActorMenuService {
  items(context: GameSceneActorMenuContext): GameSceneActorMenuItem[] {
    const items: GameSceneActorMenuItem[] = [];
    const acting = context.actingKey;
    const target = context.targetKey;

    if (context.canSelect) {
      items.push({ code: 'select', title: 'Выбрать', icon: 'mdi-cursor-move' });
    }
    if (context.canTurn) {
      items.push({ code: 'turn', title: 'Повернуть', icon: 'mdi-rotate-right' });
    }
    if (target !== null && context.canOpenCard) {
      items.push({ code: 'card', title: 'Боевой профиль', icon: 'mdi-card-account-details-outline' });
    }
    if (acting !== null && target !== null && acting !== target) {
      items.push({ code: 'attack', title: 'Атака', icon: 'mdi-sword-cross' });
    }
    if (acting !== null && target !== null && context.canCastSpell) {
      items.push({ code: 'spell', title: 'Заклинание', icon: 'mdi-auto-fix' });
    }
    if (acting !== null && target !== null && this.checkAllowed(context, acting === target)) {
      items.push({ code: 'check', title: 'Проверка', icon: 'mdi-shield-check-outline' });
    }

    return items;
  }

  /**
   * Проверка по другому участнику — совместная, по себе — одиночная.
   *
   * Смешивать нельзя: соло-проверка на чужого откроется без цели, а совместная
   * требует второго участника.
   */
  private checkAllowed(context: GameSceneActorMenuContext, self: boolean): boolean {
    return self ? context.canSoloCheck : context.canPairwiseCheck;
  }
}
