import type { ManifestZone } from '@/modules/Cards/Card/Dto/ManifestZone';

export interface ManifestMode {
  code: string;
  title: string;
  active: boolean;
  zones: ManifestZone[];
}
