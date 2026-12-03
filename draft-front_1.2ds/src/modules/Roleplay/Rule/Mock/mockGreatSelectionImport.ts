import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

/**
 * G6 «Великая селекция»: бесплатная расовая черта, дающая скидку 50% на покупку
 * карточек групп «Слух», «Зрение» и «Внешность» (только с положительной ценой).
 */
export const mockGreatSelectionImport: Rule[] = [
  {
    id: 1231,
    code: 'great-selection',
    type: 'ability',
    name: 'Великая селекция',
    description:
      'Раса целенаправленно улучшает свои органы чувств и внешность: карточки групп «Слух», «Зрение» и «Внешность» с положительной ценой покупаются за половину стоимости. Скидка не складывается с другими источниками — берётся наибольшая.',
    spaceId: 1,
    spec: {
      type: 'trait',
      zones: {},
      requirements: [],
      grants: [
        {
          level: 1,
          grants: [
            {
              type: 'purchase_discount',
              group_codes: ['hearing', 'vision', 'appearance'],
              positive_only: true,
              fraction: 0.5,
              permanent: true,
            },
          ],
        },
      ],
      parent_ability_code: null,
    },
    keywordIds: [31, 11],
    mechanics: [],
    createdAt: 1796500800,
  },
];
