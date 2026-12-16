import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestLayoutSlot } from '@/modules/Cards/Card/Dto/ManifestLayoutSlot';

export interface ManifestType {
  code: string;
  title: string;
  active: boolean;
  fields: ManifestField[];
  layout: ManifestLayoutSlot[];
}
