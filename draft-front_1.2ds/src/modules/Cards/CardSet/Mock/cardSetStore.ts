import type { FileRecord } from '@/modules/Core/File/Dto/FileRecord';
import { getFileApi } from '@/modules/Core/File/init';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';
import { cardSetFixtures } from '@/modules/Cards/CardSet/Mock/cardSetFixtures';

let sets: CardSet[] = [];
let definitions: CardDefinition[] = [];
let nextSetId = 1;
let nextDefinitionId = 1;

function resetState(): void {
  sets = structuredClone(cardSetFixtures.sets);
  definitions = structuredClone(cardSetFixtures.definitions);
  nextSetId = Math.max(0, ...sets.map((set) => set.id)) + 1;
  nextDefinitionId = Math.max(0, ...definitions.map((definition) => definition.id)) + 1;
}

resetState();

function nowUnix(): number {
  return Math.floor(Date.now() / 1000);
}

async function summaryFor(fileId: number): Promise<CardFileSummary | null> {
  try {
    const record = await getFileApi().get(fileId);
    if (record.isArchived) return null;

    return toSummary(record);
  } catch {
    return null;
  }
}

function toSummary(record: FileRecord): CardFileSummary {
  return {
    id: record.id,
    publicId: record.publicId,
    width: record.width,
    height: record.height,
    contentBox: record.contentBox,
  };
}

async function buildImages(
  definition: CardDefinition,
  manifest: RuleSetManifest,
): Promise<Pick<CardDefinition, 'image' | 'files'>> {
  const image = definition.imageId === null ? null : await summaryFor(definition.imageId);
  const files: Record<string, CardFileSummary> = {};
  if (definition.form === 'typed') {
    const schema = getTypeSchemaService().resolve(manifest, definition.types, definition.types);
    for (const field of schema.fields) {
      if (field.type !== 'image') continue;
      const value = definition.fields[field.code];
      if (typeof value !== 'number' || value <= 0) continue;
      const summary = await summaryFor(value);
      if (summary) files[field.code] = summary;
    }
  }

  return { image, files };
}

async function withImages(definition: CardDefinition): Promise<CardDefinition> {
  const set = sets.find((entry) => entry.id === definition.setId);
  const manifest = set ? rulesetStore.getByCode(set.ruleset)?.manifest : undefined;
  if (!manifest) return structuredClone(definition);
  const images = await buildImages(definition, manifest);

  return structuredClone({ ...definition, ...images });
}

/**
 * Общее in-memory состояние наборов и карт для моков Cards.
 */
export const cardSetStore = {
  reset(): void {
    resetState();
  },

  getSets(): CardSet[] {
    return sets;
  },

  getDefinitions(): CardDefinition[] {
    return definitions;
  },

  getSetById(setId: number): CardSet | undefined {
    return sets.find((entry) => entry.id === setId);
  },

  getDefinitionById(definitionId: number): CardDefinition | undefined {
    return definitions.find((entry) => entry.id === definitionId);
  },

  getActiveSetIds(): Set<number> {
    return new Set(sets.filter((set) => set.active).map((set) => set.id));
  },

  addSet(data: Omit<CardSet, 'id' | 'createdAt' | 'updatedAt'>): CardSet {
    const stamp = nowUnix();
    const set: CardSet = { id: nextSetId++, ...data, createdAt: stamp, updatedAt: stamp };
    sets.push(set);

    return set;
  },

  saveSet(set: CardSet): void {
    sets = sets.map((entry) => (entry.id === set.id ? set : entry));
  },

  addDefinition(data: Omit<CardDefinition, 'id' | 'createdAt' | 'updatedAt'>): CardDefinition {
    const stamp = nowUnix();
    const definition: CardDefinition = { id: nextDefinitionId++, ...data, createdAt: stamp, updatedAt: stamp };
    definitions.push(definition);

    return definition;
  },

  saveDefinition(definition: CardDefinition): void {
    definitions = definitions.map((entry) => (entry.id === definition.id ? definition : entry));
  },

  async createDefinitionView(definition: CardDefinition): Promise<CardDefinition> {
    return withImages(definition);
  },
};
