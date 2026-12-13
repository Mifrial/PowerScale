import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';

/** Страница наборов моделек в админке. */
export interface StandeePage {
  /** Наборы страницы. */
  items: StandeePack[];
  /** Всего наборов. */
  total: number;
}
