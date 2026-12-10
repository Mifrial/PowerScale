import dragonbornPreview from '@/assets/standee/dragonborn/dragonborn_front.png';
import type { CharacterAppearancePack } from '@/modules/Roleplay/Character/Dto/CharacterAppearancePack';

/**
 * Наборы спрайтов, доступные игроку в шаге «Отображение».
 *
 * Кадры наборов лежат во фронте (`assets/standee/<code>`), а рисует их сцена по
 * тому же коду. Новый набор — папка кадров плюс строка здесь и в каталоге сцены.
 */
export const CHARACTER_APPEARANCE_PACKS: readonly CharacterAppearancePack[] = [
  {
    code: 'dragonborn',
    title: 'Драконид',
    preview: dragonbornPreview,
  },
];
