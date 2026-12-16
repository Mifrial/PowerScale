import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';

export const cardGuideFixtures: CardGuideSection[] = [
  {
    id: 1,
    ruleset: 'dki',
    position: 1,
    title: 'Ход и фазы',
    html: '<p>В начале хода игрок восстанавливает Ману.</p>',
    active: true,
  },
  {
    id: 2,
    ruleset: 'dki',
    position: 2,
    title: 'Бой и Стенки',
    html: '<p><strong>Стена X</strong> прикрывает существ и героя.</p><ul><li>Стена не может атаковать.</li></ul>',
    active: true,
  },
  {
    id: 3,
    ruleset: 'dki',
    position: 3,
    title: 'Словарь ключевых слов',
    html: '<p><em>Ускорение</em> позволяет атаковать сразу после розыгрыша.</p>',
    active: true,
  },
  {
    id: 4,
    ruleset: 'duel',
    position: 1,
    title: 'Дуэль',
    html: '<p>Бойцы сравнивают Силу и Ловкость.</p>',
    active: true,
  },
];
