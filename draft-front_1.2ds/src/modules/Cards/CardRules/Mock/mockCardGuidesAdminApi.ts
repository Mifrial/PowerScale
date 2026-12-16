import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardGuidesAdminApi } from '@/modules/Cards/CardRules/Interface/ICardGuidesAdminApi';
import type { CardGuideSection } from '@/modules/Cards/CardRules/Dto/CardGuideSection';
import type { CardGuideSectionCreateRequest } from '@/modules/Cards/CardRules/Dto/CardGuideSectionCreateRequest';
import type { CardGuideSectionUpdateRequest } from '@/modules/Cards/CardRules/Dto/CardGuideSectionUpdateRequest';
import { cardGuideValidationService } from '@/modules/Cards/CardRules/Service/Instance/cardGuideValidationService';
import { cardGuideStore } from '@/modules/Cards/CardRules/Mock/cardGuideStore';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';

function assertRulesetExists(ruleset: string): string {
  const code = ruleset.trim();
  if (!rulesetStore.getByCode(code)) {
    throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');
  }

  return code;
}

function requireSection(id: number): CardGuideSection {
  const section = cardGuideStore.getById(id);
  if (!section) throw new ActionFailure('CARD_NOT_FOUND', 'Раздел правил не найден');

  return section;
}

function validatedPayload(title: string, html: string): { title: string; html: string } {
  const result = cardGuideValidationService.validateSection(title, html);
  if (!result.payload) {
    const field = Object.keys(result.errors)[0] ?? 'title';
    const message = result.errors[field] ?? 'Некорректный раздел';

    throw new ActionFailure('CARD_INVALID', message, { field });
  }

  return result.payload;
}

export const mockCardGuidesAdminApi: ICardGuidesAdminApi = {
  async getList(ruleset: string, _signal?: AbortSignal): Promise<CardGuideSection[]> {
    return cardGuideStore.getByRuleset(assertRulesetExists(ruleset), true);
  },

  async get(id: number, _signal?: AbortSignal): Promise<CardGuideSection> {
    return requireSection(id);
  },

  async create(request: CardGuideSectionCreateRequest, _signal?: AbortSignal): Promise<CardGuideSection> {
    const ruleset = assertRulesetExists(request.ruleset);
    const payload = validatedPayload(request.title, request.html);
    const existing = cardGuideStore.getByRuleset(ruleset, true);
    const nextPosition = existing.reduce((max, section) => Math.max(max, section.position), 0) + 1;
    const nextId = cardGuideStore.getAll().reduce((max, section) => Math.max(max, section.id), 0) + 1;
    const section: CardGuideSection = {
      id: nextId,
      ruleset,
      position: nextPosition,
      title: payload.title,
      html: payload.html,
      active: true,
    };
    cardGuideStore.mutate((draft) => [...draft, structuredClone(section)]);

    return structuredClone(section);
  },

  async update(request: CardGuideSectionUpdateRequest, _signal?: AbortSignal): Promise<CardGuideSection> {
    const current = requireSection(request.id);
    const payload = validatedPayload(request.title, request.html);
    const updated: CardGuideSection = {
      ...current,
      title: payload.title,
      html: payload.html,
    };
    cardGuideStore.mutate((draft) =>
      draft.map((section) => (section.id === current.id ? structuredClone(updated) : section)),
    );

    return structuredClone(updated);
  },

  async setActive(id: number, active: boolean, _signal?: AbortSignal): Promise<CardGuideSection> {
    const current = requireSection(id);
    const updated: CardGuideSection = { ...current, active };
    cardGuideStore.mutate((draft) =>
      draft.map((section) => (section.id === current.id ? structuredClone(updated) : section)),
    );

    return structuredClone(updated);
  },

  async reorder(ruleset: string, ids: number[], _signal?: AbortSignal): Promise<void> {
    const code = assertRulesetExists(ruleset);
    const existing = cardGuideStore.getByRuleset(code, true);
    const existingIds = existing.map((section) => section.id).sort((left, right) => left - right);
    const suppliedIds = [...ids].sort((left, right) => left - right);
    const isValid =
      ids.every((id) => Number.isInteger(id)) &&
      new Set(ids).size === ids.length &&
      existingIds.length === suppliedIds.length &&
      existingIds.every((id, index) => id === suppliedIds[index]);
    if (!isValid) {
      throw new ActionFailure('CARD_INVALID', 'Некорректный порядок разделов', { field: 'ids' });
    }

    cardGuideStore.mutate((draft) => {
      const positions = new Map(ids.map((id, index) => [id, index + 1]));

      return draft.map((section) =>
        section.ruleset === code ? { ...section, position: positions.get(section.id) ?? section.position } : section,
      );
    });
  },
};
