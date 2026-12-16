import type { StartingSource } from '@/modules/Cards/Card/Enum/StartingSource';

export interface ManifestStarting {
  source: StartingSource;
  count?: number;
  min?: number;
  max?: number;
  shuffle?: boolean;
}
