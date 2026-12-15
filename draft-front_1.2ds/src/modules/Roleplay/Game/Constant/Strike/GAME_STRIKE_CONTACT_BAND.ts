import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/**
 * Контактная зона дистанции удара: край ближе четверти ипари считается нулём.
 *
 * Ноль — нижняя граница: фигуры не могут пересечься, а сетка и мышь не дают
 * встать ровно на окружность контакта. Повторяет PHP-константу
 * `GameStrikeSceneGeometry::CONTACT_BAND_*`.
 */
export const GAME_STRIKE_CONTACT_BAND: DimensionalNumberValue = { base: 1, size: -2 };
