/** Пункт выпадающего меню команды рейла. */
export interface SessionCommandMenuItem {
  id: string;
  title: string;
  active: boolean;
  run: () => void;
}
