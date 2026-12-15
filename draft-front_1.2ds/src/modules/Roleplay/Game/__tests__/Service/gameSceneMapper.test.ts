import { describe, expect, it } from 'vitest';
import type { GamePiece } from '@/modules/Roleplay/Game/Dto/Scene/GamePiece';
import type { GameSceneGeometry } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneGeometry';
import { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';

const piece: GamePiece = {
  id: 7,
  pieceKind: 'npc',
  actorKind: 'npc',
  actorId: 3,
  objectTemplateId: null,
  label: 'Стражник',
  boardId: 11,
  x: 100,
  y: 120,
  surfaceLevel: 0,
  facing: 90,
  radius: 18,
  clearanceRadius: 9,
  height: null,
  tint: null,
  isPlaced: true,
  isHidden: false,
  controlMode: 'master',
  version: 4,
  canMove: true,
};

describe('GameSceneMapper', () => {
  it('переводит фигуру в актора с цветом вида и версией', () => {
    const actor = new GameSceneMapper().toActor(piece);

    expect(actor.id).toBe(7);
    expect(actor.boardId).toBe(11);
    expect(actor.label).toBe('Стражник');
    expect(actor.pieceKind).toBe('npc');
    expect(actor.pieceVersion).toBe(4);
    expect(actor.tint).toBe(0xef4444);
    expect(actor.canMove).toBe(true);
  });

  it('не отдаёт рендереру неразмещённые фигуры', () => {
    const actors = new GameSceneMapper().toActors([piece, { ...piece, id: 8, isPlaced: false, boardId: null }]);

    expect(actors.map((actor) => actor.id)).toEqual([7]);
  });

  it('заполняет общий SceneDetail недостающими полями локации', () => {
    const geometry: GameSceneGeometry = {
      id: 20,
      gameId: 5,
      sourceLocationId: 1,
      sourceVersion: 2,
      name: 'Мельница',
      folderCode: '',
      description: '',
      resolution: 64,
      schemaVersion: 1,
      lighting: 'day',
      weather: 'none',
      allowBlockedPlacement: false,
      status: 'draft',
      battlegroundPolicy: 'freeform',
      isCurrent: false,
      isEnabled: true,
      showGrid: true,
      snapToGrid: true,
      geometryVersion: 3,
      stateVersion: 4,
      createdAt: 1,
      updatedAt: 2,
      canEdit: true,
      boards: [],
      elements: [],
      enclosures: [],
    };

    const detail = new GameSceneMapper().toDetail(geometry);

    expect(detail.id).toBe(20);
    expect(detail.version).toBe(3);
    expect(detail.isArchived).toBe(false);
    expect(detail.canEdit).toBe(true);
    expect(detail.gridOnTop).toBe(true);
  });

  it('не поднимает сетку в сцене с другой политикой', () => {
    const detail = new GameSceneMapper().toDetail({
      id: 21,
      gameId: 5,
      sourceLocationId: 1,
      sourceVersion: 2,
      name: 'Арена',
      folderCode: '',
      description: '',
      resolution: 64,
      schemaVersion: 1,
      lighting: 'day',
      weather: 'none',
      allowBlockedPlacement: false,
      status: 'draft',
      battlegroundPolicy: 'grid',
      isCurrent: false,
      isEnabled: true,
      showGrid: true,
      snapToGrid: true,
      geometryVersion: 1,
      stateVersion: 1,
      createdAt: 1,
      updatedAt: 2,
      canEdit: true,
      boards: [],
      elements: [],
      enclosures: [],
    });

    expect(detail.gridOnTop).toBe(false);
  });
});
