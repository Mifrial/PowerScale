import type { SceneActorAura } from '@/modules/Roleplay/Scene/Dto/SceneActorAura';
import type { SceneActorCaption } from '@/modules/Roleplay/Scene/Dto/SceneActorCaption';
import type { SceneActorAppearance } from '@/modules/Roleplay/Scene/Dto/SceneActorAppearance';
import type { SceneBase } from '@/modules/Roleplay/Scene/Dto/SceneBase';

/**
 * Актор на поле: стендалка с якорем в ногах.
 *
 * Позиция и состояние принадлежат игре; рендерер только рисует. `facing` —
 * 0–359°, 0 смотрит вправо по экрану, дальше по часовой (как `atan2`).
 */
export interface SceneActor {
  id: number;
  /** Поле, в координатах которого задана точка; по умолчанию — активное. */
  boardId?: number;
  /** Мировой x точки под ногами. */
  x: number;
  /** Мировой y точки под ногами: по нему идёт Y-сортировка. */
  y: number;
  /** Куда смотрит, градусы. */
  facing: number;
  /** Радиус описывающего круга footprint в единицах сцены. */
  radius: number;
  /** База фигуры: эллипс или капсула; без неё рисуется круг по `radius`. */
  base?: SceneBase;
  /** Рост тела в единицах сцены; от него считаются глаза и цель обзора. */
  height?: number;
  /** Радиус обзора в единицах сцены; у предпросмотра задаётся отдельно. */
  sightRadius?: number;
  /** Тинт стендалки. */
  tint: number;
  /** Внешность: манекен с цветом или набор кадров; нет — рисуется процедурный манекен в `tint`. */
  appearance?: SceneActorAppearance;
  label: string;
  /** Вторая строка под именем: ОД или состояние; нет — подписи нет. */
  caption?: SceneActorCaption;
  /** Зацикленная аура состояния; нет — аура не рисуется. */
  aura?: SceneActorAura;
  /** Выбран в предпросмотре или в режиме расстановки. */
  selected?: boolean;
  /** Под курсором: подсветка кольца на холсте. */
  hovered?: boolean;
  /** Позиция недопустима: кольцо становится красным. */
  invalid?: boolean;
  /** Призрак: скрыт от текущего наблюдателя, но виден ведущему. */
  ghost?: boolean;
  /** Маркер целевой точки режима движения. */
  target?: boolean;
  /** Скрыт перекрытием чужого этажа: не рисуется и не ловится кликом. */
  hidden?: boolean;
  /** Уровень поверхности: 0 — земля, больше — настил. */
  level?: number;
  /** Стоит под более высокой поверхностью: рисуется приглушённо. */
  underDeck?: boolean;
}
