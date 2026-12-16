import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestLayoutBlock } from '@/modules/Cards/Card/Dto/ManifestLayoutBlock';

export interface ManifestType {
  code: string;
  title: string;
  active: boolean;
  fields: ManifestField[];
  layout: ManifestLayoutBlock[];
}
