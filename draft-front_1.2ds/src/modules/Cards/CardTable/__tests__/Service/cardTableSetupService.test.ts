import { beforeEach, describe, expect, it } from 'vitest';
import { registerFileApi } from '@/modules/Core/File/init';
import { mockFileApi, resetMockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import { resetMockRulesets, rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { resetMockCardSetApi, mockCardSetApi } from '@/modules/Cards/CardSet/Mock/mockCardSetApi';
import { resetMockCardDeckApi } from '@/modules/Cards/CardDeck/Mock/mockCardDeckApi';
import { mockCardTableApi, resetMockCardTableApi } from '@/modules/Cards/CardTable/Mock/mockCardTableApi';
import { cardTableSetupService } from '@/modules/Cards/CardTable/Service/Instance/cardTableSetupService';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';

beforeEach(() => {
  resetMockCardTableApi();
  resetMockCardDeckApi();
  resetMockCardSetApi();
  resetMockFileApi();
  resetMockRulesets();
  registerFileApi(mockFileApi);
});

describe('CardTableSetupService', () => {
  it('находит manual-зоны по манифесту, любые коды, а не только hero/battlefield', () => {
    const custom: RuleSetManifest = {
      code: 'dki',
      title: 'DKI',
      tokenTypes: [],
      types: [],
      modes: [
        {
          code: 'commander',
          title: 'Командир',
          active: true,
          zones: [
            {
              code: 'custom_manual',
              title: 'Особая зона',
              scope: 'seat',
              kind: 'storage',
              visibility: 'public',
              ownerOnly: true,
              active: true,
              starting: { source: 'manual', min: 0, max: 2 },
            },
            {
              code: 'board_manual',
              title: 'Стол',
              scope: 'table',
              kind: 'storage',
              visibility: 'public',
              ownerOnly: false,
              active: true,
              starting: { source: 'manual', min: 0, max: 1 },
            },
            {
              code: 'deck',
              title: 'Колода',
              scope: 'seat',
              kind: 'deck',
              visibility: 'private',
              ownerOnly: true,
              active: true,
              starting: { source: 'seatDeck', shuffle: true },
            },
          ],
        },
      ],
    };
    expect(cardTableSetupService.getManualZones(custom, 'commander', 'seat').map((zone) => zone.code)).toEqual([
      'custom_manual',
    ]);
    expect(cardTableSetupService.getManualZones(custom, 'commander', 'table').map((zone) => zone.code)).toEqual([
      'board_manual',
    ]);
    expect(cardTableSetupService.needsDeck(custom, 'commander')).toBe(true);
  });

  it('лимиты min/max, активность типов и payload; DKI manual-зоны', async () => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Стол',
      seats: [{}, {}],
    });
    const manifest = created.manifest;
    expect(cardTableSetupService.getManualZones(manifest, 'commander', 'seat').map((zone) => zone.code)).toEqual([
      'hero',
      'battlefield',
    ]);
    expect(cardTableSetupService.needsDeck(manifest, 'commander')).toBe(true);
    const hero = (await mockCardSetApi.getCard(1))!;
    const wall = (await mockCardSetApi.getCard(3))!;
    let choices = cardTableSetupService.addDefinition(manifest, 'commander', 'seat', 'hero', hero, []);
    expect(choices[0]?.definitionIds).toEqual([1]);
    expect(cardTableSetupService.canAddDefinition(manifest, 'commander', 'seat', 'hero', wall, [1])).toBe(false);
    choices = cardTableSetupService.addDefinition(manifest, 'commander', 'seat', 'battlefield', wall, choices);
    expect(cardTableSetupService.canAddDefinition(manifest, 'commander', 'seat', 'battlefield', wall, [wall.id])).toBe(
      true,
    );
    const duplicated = cardTableSetupService.addDefinition(manifest, 'commander', 'seat', 'battlefield', wall, choices);
    expect(cardTableSetupService.getSelectedIds(duplicated, 'battlefield')).toEqual([wall.id, wall.id]);
    choices = cardTableSetupService.removeDefinition('battlefield', wall.id, duplicated);
    expect(cardTableSetupService.getSelectedIds(choices, 'battlefield')).toEqual([wall.id]);
    choices = cardTableSetupService.removeDefinition('battlefield', wall.id, choices);
    expect(choices.find((zone) => zone.zoneCode === 'battlefield')).toBeUndefined();
    const duplicatedByPosition = cardTableSetupService.addDefinition(
      manifest,
      'commander',
      'seat',
      'battlefield',
      wall,
      cardTableSetupService.addDefinition(manifest, 'commander', 'seat', 'battlefield', wall, []),
    );
    const afterFirstRemoved = cardTableSetupService.removeDefinitionAt('battlefield', 0, duplicatedByPosition);
    expect(cardTableSetupService.getSelectedIds(afterFirstRemoved, 'battlefield')).toEqual([wall.id]);
    const afterSecondRemoved = cardTableSetupService.removeDefinitionAt('battlefield', 0, afterFirstRemoved);
    expect(afterSecondRemoved).toEqual([]);
    choices = cardTableSetupService.removeDefinition('hero', hero.id, choices);
    expect(choices).toEqual([]);
    expect(cardTableSetupService.buildSeatCreate([null, 2])).toEqual([{ reservedUserId: null }, { reservedUserId: 2 }]);
  });

  it('readiness стула и стола: дека нужна только при seatDeck/drawFromDeck, все резервы заняты', async () => {
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Стол',
      seats: [{}, { reservedUserId: 2 }],
    });
    const seatId = created.mySeatId!;
    let ready = cardTableSetupService.isSeatReady(created, seatId);
    expect(ready.ready).toBe(false);
    expect(ready.reasons.join(' ')).toContain('дека');
    const withDeck = await mockCardTableApi.setSeatDeck({
      id: created.table.id,
      seatId,
      deckId: 1,
      expectedVersion: 1,
    });
    const withHero = await mockCardTableApi.setSeatSetup({
      id: created.table.id,
      seatId,
      zones: [{ zoneCode: 'hero', definitionIds: [1] }],
      expectedVersion: withDeck.table.version,
    });
    ready = cardTableSetupService.isSeatReady(withHero, seatId);
    expect(ready.ready).toBe(true);
    const tableReady = cardTableSetupService.isTableReady(withHero, 1);
    expect(tableReady.ready).toBe(false);
    expect(tableReady.reasons.join(' ')).toContain('резервированные');
    // Стул без фиксированной deck-зоны (source=none) деку не требует.
    const record = rulesetStore.getByCode('dki')!;
    const noDeckManifest = structuredClone(record.manifest);
    noDeckManifest.modes[0]!.zones = noDeckManifest.modes[0]!.zones.map((zone) => ({
      ...zone,
      starting:
        zone.kind === 'deck' || zone.starting.source === 'drawFromDeck' ? { source: 'none' as const } : zone.starting,
    }));
    expect(cardTableSetupService.needsDeck(noDeckManifest, 'commander')).toBe(false);
  });

  it('приватные manual-зоны чужого стула не блокируют готовность хоста', async () => {
    rulesetStore.mutate((records) =>
      records.map((record) => {
        if (record.code !== 'dki') return record;
        const manifest = structuredClone(record.manifest);
        const hero = manifest.modes[0]!.zones.find((zone) => zone.code === 'hero');
        if (hero) hero.visibility = 'private';

        return { ...record, manifest };
      }),
    );
    const created = await mockCardTableApi.createTable({
      ruleset: 'dki',
      mode: 'commander',
      name: 'Стол',
      seats: [{}, { reservedUserId: 2 }],
    });
    const seat1 = created.seats[0]!;
    const seat2 = created.seats[1]!;
    cardTableStore.getSeats().find((seat) => seat.id === seat2.id)!.userId = 2;
    cardTableStore.getSeats().find((seat) => seat.id === seat2.id)!.deckId = 1;
    await mockCardTableApi.setSeatDeck({ id: created.table.id, seatId: seat1.id, deckId: 1, expectedVersion: 1 });
    await mockCardTableApi.setSeatSetup({
      id: created.table.id,
      seatId: seat1.id,
      zones: [{ zoneCode: 'hero', definitionIds: [1] }],
      expectedVersion: 2,
    });
    cardTableStore.replaceSetupChoices([
      ...cardTableStore.getSetupChoices(),
      {
        tableId: created.table.id,
        seatId: seat2.id,
        scopeKey: `seat:${seat2.id}`,
        zoneCode: 'hero',
        definitionId: 1,
        position: 0,
      },
    ]);
    const detail = await mockCardTableApi.getTable(created.table.id);
    expect(detail.setup?.seats[1]?.zones).toEqual([]);
    const readiness = cardTableSetupService.isTableReady(detail, 1);
    expect(readiness.ready).toBe(true);
  });

  describe('CardTableSetupService: hotSeat', () => {
    it('buildSeatCreate без резервов и готовность всех стульев с деками/сетапом', async () => {
      expect(cardTableSetupService.buildSeatCreate([null, null, null], true)).toEqual([{}, {}, {}]);
      expect(cardTableSetupService.buildSeatCreate([null, 2], false)).toEqual([
        { reservedUserId: null },
        { reservedUserId: 2 },
      ]);

      const created = await mockCardTableApi.createTable({
        ruleset: 'dki',
        mode: 'commander',
        name: 'Хот-сит',
        hotSeat: true,
        seats: [{}, {}, {}],
      });
      expect(created.seats.every((seat) => seat.userId === 1)).toBe(true);
      expect(cardTableSetupService.isSeatReady(created, created.seats[1]!.id).ready).toBe(false);
      expect(cardTableSetupService.isSeatReady(created, created.seats[1]!.id).reasons.join(' ')).not.toContain(
        'не занят',
      );
      const initial = cardTableSetupService.isTableReady(created, 1);
      expect(initial.ready).toBe(false);
      for (const position of [1, 2, 3]) {
        expect(initial.reasons.join(' ')).toContain(`Стул ${position}`);
      }
      expect(initial.reasons.join(' ')).toContain('не выбрана дека');
      expect(initial.reasons.join(' ')).not.toContain('резервированные');

      let version = created.table.version;
      for (const seat of created.seats) {
        const withDeck = await mockCardTableApi.setSeatDeck({
          id: created.table.id,
          seatId: seat.id,
          deckId: 1,
          expectedVersion: version,
        });
        version = withDeck.table.version;
        const withSetup = await mockCardTableApi.setSeatSetup({
          id: created.table.id,
          seatId: seat.id,
          zones: [{ zoneCode: 'hero', definitionIds: [1] }],
          expectedVersion: version,
        });
        version = withSetup.table.version;
      }
      const detail = await mockCardTableApi.getTable(created.table.id);
      const ready = cardTableSetupService.isTableReady(detail, 1);
      expect(ready.ready).toBe(true);
      expect(ready.reasons).toEqual([]);
    });
  });
});
