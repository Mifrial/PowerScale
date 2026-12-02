import type { MapCityOptions } from '@/modules/Roleplay/Map/Dto/MapCityOptions';

/** Стартовые параметры штампа для типа места. */
export type MapCityDefaults = Pick<
  MapCityOptions,
  'radius' | 'irregularity' | 'rings' | 'gates' | 'citadel' | 'suburb' | 'density'
>;
