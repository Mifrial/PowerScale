import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestLayoutSlot } from '@/modules/Cards/Card/Dto/ManifestLayoutSlot';

export interface TypeSchema {
  fields: ManifestField[];
  slots: ManifestLayoutSlot[];
}
