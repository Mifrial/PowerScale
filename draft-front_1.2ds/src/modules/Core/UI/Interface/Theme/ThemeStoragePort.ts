import type { ThemeCacheEntry } from '@/modules/Core/UI/Dto/Theme/ThemeCacheEntry';
import type { ThemeStorageScope } from '@/modules/Core/UI/Enum/Theme/ThemeStorageScope';

export interface ThemeStoragePort {
  read(scope: ThemeStorageScope): ThemeCacheEntry | null;
  write(scope: ThemeStorageScope, entry: ThemeCacheEntry): void;
  clear(scope: ThemeStorageScope): void;
  readLastActiveScope(): ThemeStorageScope;
  writeLastActiveScope(scope: ThemeStorageScope): void;
}
