import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';
import { cardGuideFixtures } from '@/modules/Cards/CardRules/Mock/cardGuideFixtures';

let sections: CardGuideSection[] = structuredClone(cardGuideFixtures);

export const cardGuideStore = {
  getAll(): CardGuideSection[] {
    return structuredClone(sections);
  },

  getByRuleset(ruleset: string, includeInactive = false): CardGuideSection[] {
    return structuredClone(
      sections
        .filter((section) => section.ruleset === ruleset && (includeInactive || section.active))
        .sort((left, right) => left.position - right.position || left.id - right.id),
    );
  },

  getById(id: number): CardGuideSection | null {
    const found = sections.find((section) => section.id === id);

    return found ? structuredClone(found) : null;
  },

  mutate(mutator: (draft: CardGuideSection[]) => CardGuideSection[]): void {
    sections = structuredClone(mutator(structuredClone(sections)));
  },

  reset(): void {
    sections = structuredClone(cardGuideFixtures);
  },
};

export function resetMockCardGuides(): void {
  cardGuideStore.reset();
}
