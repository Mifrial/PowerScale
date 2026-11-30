/** Пункт выпадающего меню команды рейла. */
export interface SessionCommandMenuItem {
  id: string;
  title: string;
  icon?: string;
  active: boolean;
  disabled?: boolean;
  run: () => void;
}
