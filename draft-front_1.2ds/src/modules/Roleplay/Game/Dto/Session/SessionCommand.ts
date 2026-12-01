import type { SessionCommandGroup } from '@/modules/Roleplay/Game/Dto/Session/SessionCommandGroup';
import type { SessionCommandMenuItem } from '@/modules/Roleplay/Game/Dto/Session/SessionCommandMenuItem';
import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';

/** Команда левого рейла: обычная кнопка или меню с пунктами. */
export interface SessionCommand {
  id: string;
  group: SessionCommandGroup;
  /** Панель, которой управляет переключатель: по ней иконка переставляется. */
  panelId?: SessionPanelId;
  title: string;
  icon: string;
  visible: boolean;
  disabled?: boolean;
  /** Команда-переключатель: подсвечивается, когда включена. */
  active?: boolean;
  /** Цвет иконки команды, если он отличается от обычного. */
  color?: string;
  /** Акцентная команда: заливка вместо прозрачной кнопки. */
  accent?: boolean;
  run?: () => void;
  items?: SessionCommandMenuItem[];
  /** Меню раскрывается при наведении, а не по клику. */
  hoverMenu?: boolean;
  /** Пункты меню — компактный ряд иконок, а не список строк. */
  compactMenu?: boolean;
}
