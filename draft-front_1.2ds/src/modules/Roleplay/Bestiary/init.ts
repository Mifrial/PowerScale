import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import { registerMenuItem } from '@/modules/Core/UI/init';
import { BESTIARY_MENU_ITEM } from '@/modules/Roleplay/Bestiary/Constant/Navigation/BESTIARY_MENU_ITEM';
import type { IBestiaryApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryApi';
import type { IBestiaryPickerApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryPickerApi';
import type { IBestiaryPackApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryPackApi';
import type { IBestiaryPackPickerApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryPackPickerApi';

/** Регистрирует транспорт бестиария в ServiceLocator. */
export function registerBestiaryApi(api: IBestiaryApi): void {
  serviceLocator.set('Roleplay.Bestiary.Service.BestiaryApi', api);
  serviceLocator.set('Roleplay.Bestiary.Service.BestiaryPickerApi', api satisfies IBestiaryPickerApi);
}

/** Регистрирует транспорт паков и узкий фасад пикера по вариациям. */
export function registerBestiaryPackApi(api: IBestiaryPackApi & IBestiaryPackPickerApi): void {
  serviceLocator.set('Roleplay.Bestiary.Service.BestiaryPackApi', api);
  serviceLocator.set('Roleplay.Bestiary.Service.BestiaryPackPickerApi', api satisfies IBestiaryPackPickerApi);
}

/** Регистрирует пункт меню бестиария. */
export function registerBestiaryModule(): void {
  registerMenuItem(BESTIARY_MENU_ITEM);
}

/** Возвращает зарегистрированный транспорт бестиария. */
export function getBestiaryApi(): IBestiaryApi {
  return serviceLocator.get('Roleplay.Bestiary.Service.BestiaryApi');
}

/** Возвращает фасад пикера, не требующий от Game знать транспорт целиком. */
export function getBestiaryPickerApi(): IBestiaryPickerApi {
  return serviceLocator.get('Roleplay.Bestiary.Service.BestiaryPickerApi');
}

/** Возвращает транспорт редактора паков. */
export function getBestiaryPackApi(): IBestiaryPackApi {
  return serviceLocator.get('Roleplay.Bestiary.Service.BestiaryPackApi');
}

/** Возвращает узкий фасад пикера по вариациям паков. */
export function getBestiaryPackPickerApi(): IBestiaryPackPickerApi {
  return serviceLocator.get('Roleplay.Bestiary.Service.BestiaryPackPickerApi');
}
