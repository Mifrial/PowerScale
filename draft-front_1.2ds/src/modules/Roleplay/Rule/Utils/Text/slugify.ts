import { slugify as coreSlugify } from '@/modules/Core/UI/Utils/Text/slugify';

/**
 * Транслитерация в латинский код правила (`[a-z0-9-_]`); при пустом вводе — `rule`.
 */
export function slugify(name: string): string {
  return coreSlugify(name, 'rule');
}
