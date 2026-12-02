import type { MapCityOptions } from '@/modules/Roleplay/Map/Dto/MapCityOptions';

/** Стартовое пятно для типа места. */
export type MapCityDefaults = Pick<MapCityOptions, 'radius' | 'irregularity'>;
