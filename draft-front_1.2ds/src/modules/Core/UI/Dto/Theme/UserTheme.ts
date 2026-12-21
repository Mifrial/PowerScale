import type { ThemeSeeds } from '@/modules/Core/UI/Dto/Theme/ThemeSeeds';

/** Пользовательская тема аккаунта из theme.getState. */
export interface UserTheme {
  id: number;
  /** Канонический `user-<id>`. */
  ref: string;
  title: string;
  seeds: ThemeSeeds;
  /** Unix-время в секундах. */
  createdAt: number;
  /** Unix-время в секундах. */
  updatedAt: number;
}
