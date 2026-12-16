import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardRulesetsAdminApi } from '@/modules/Cards/Card/Interface/ICardRulesetsAdminApi';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { manifestMutationService } from '@/modules/Cards/Card/Service/Instance/manifestMutationService';
import { manifestValidationService } from '@/modules/Cards/Card/Service/Instance/manifestValidationService';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';

export const mockCardRulesetsAdminApi: ICardRulesetsAdminApi = {
  async getList(_signal?: AbortSignal): Promise<RuleSetRecord[]> {
    return rulesetStore.getAll();
  },

  async get(id: number, _signal?: AbortSignal): Promise<RuleSetRecord> {
    const record = rulesetStore.getAll().find((entry) => entry.id === id);
    if (!record) throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');

    return record;
  },

  async create(manifest: RuleSetManifest, _signal?: AbortSignal): Promise<RuleSetRecord> {
    const errors = manifestValidationService.validate(manifest);
    if (errors.length > 0) throw new ActionFailure('CARD_MANIFEST_INVALID', errors[0] ?? 'Манифест неверен');
    if (rulesetStore.getAll().some((entry) => entry.code === manifest.code)) {
      throw new ActionFailure('CARD_INVALID', 'Код системы уже занят');
    }

    const nextId = rulesetStore.getAll().reduce((maxId, entry) => Math.max(maxId, entry.id), 0) + 1;
    const record: RuleSetRecord = {
      id: nextId,
      code: manifest.code,
      active: true,
      manifest: structuredClone(manifest),
    };
    rulesetStore.mutate((records) => [...records, record]);

    return structuredClone(record);
  },

  async update(id: number, manifest: RuleSetManifest, _signal?: AbortSignal): Promise<RuleSetRecord> {
    const current = rulesetStore.getAll().find((entry) => entry.id === id);
    if (!current) throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');
    const errors = manifestValidationService.validate(manifest);
    if (errors.length > 0) throw new ActionFailure('CARD_MANIFEST_INVALID', errors[0] ?? 'Манифест неверен');
    if (manifest.code !== current.code) {
      throw new ActionFailure('CARD_MANIFEST_INVALID', 'Код системы нельзя изменить');
    }

    const conflict = manifestMutationService.findPreservedConflict(current.manifest, manifest);
    if (conflict) {
      throw new ActionFailure('CARD_RULESET_CONFLICT', 'Сохранённый код нельзя удалить', conflict);
    }

    const updated: RuleSetRecord = { ...current, manifest: structuredClone(manifest) };
    rulesetStore.mutate((records) => records.map((entry) => (entry.id === id ? updated : entry)));

    return structuredClone(updated);
  },

  async setActive(id: number, active: boolean, _signal?: AbortSignal): Promise<RuleSetRecord> {
    const current = rulesetStore.getAll().find((entry) => entry.id === id);
    if (!current) throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');
    const updated: RuleSetRecord = { ...current, active };
    rulesetStore.mutate((records) => records.map((entry) => (entry.id === id ? updated : entry)));

    return structuredClone(updated);
  },
};
