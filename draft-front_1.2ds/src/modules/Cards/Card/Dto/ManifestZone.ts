import type { ZoneKind } from '@/modules/Cards/Card/Enum/ZoneKind';
import type { ZoneScope } from '@/modules/Cards/Card/Enum/ZoneScope';
import type { ZoneVisibility } from '@/modules/Cards/Card/Enum/ZoneVisibility';
import type { ManifestStarting } from '@/modules/Cards/Card/Dto/ManifestStarting';

export interface ManifestZone {
  code: string;
  title: string;
  scope: ZoneScope;
  kind: ZoneKind;
  visibility: ZoneVisibility;
  ownerOnly: boolean;
  active: boolean;
  publicFace?: boolean;
  starting: ManifestStarting;
}
