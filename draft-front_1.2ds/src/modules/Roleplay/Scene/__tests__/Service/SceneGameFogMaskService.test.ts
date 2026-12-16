import { describe, expect, it } from 'vitest';
import { SceneGameFogMaskService } from '@/modules/Roleplay/Scene/Service/SceneGameFogMaskService';

const setBit = (bytes: Uint8Array, index: number): void => {
  bytes[index >> 3] |= 1 << (index % 8);
};

describe('SceneGameFogMaskService', () => {
  it('строит сглаженный контур области без клетчатых углов', () => {
    const width = 32;
    const height = 32;
    const bytes = new Uint8Array(Math.ceil((width * height) / 8));
    for (let y = 4; y < 28; y += 1) {
      for (let x = 4; x < 28; x += 1) {
        if (x + y <= 42) setBit(bytes, y * width + x);
      }
    }

    const loops = new SceneGameFogMaskService().contours(width, height, 16, 64, bytes);
    expect(loops).toHaveLength(1);
    const loop = loops[0];
    expect(loop.length).toBeGreaterThan(20);

    // У сглаженной кривой соседние отрезки поворачивают плавно, а не на 90°.
    let maxTurn = 0;
    for (let index = 0; index < loop.length; index += 1) {
      const previous = loop[(index - 1 + loop.length) % loop.length];
      const current = loop[index];
      const next = loop[(index + 1) % loop.length];
      const a = Math.atan2(current.y - previous.y, current.x - previous.x);
      const b = Math.atan2(next.y - current.y, next.x - current.x);
      let turn = Math.abs(b - a);
      if (turn > Math.PI) turn = Math.PI * 2 - turn;
      maxTurn = Math.max(maxTurn, turn);
    }
    expect(maxTurn).toBeLessThan(Math.PI / 4);
  });

  it('рисует три состояния через вырезание областей', () => {
    const width = 8;
    const height = 8;
    const visible = new Uint8Array(8);
    const explored = new Uint8Array(8);
    setBit(visible, 2 * width + 2);
    setBit(explored, 2 * width + 2);
    setBit(explored, 2 * width + 3);

    const operations: string[] = [];
    const context = {
      canvas: { width: 64, height: 64 },
      fillStyle: '',
      globalCompositeOperation: 'source-over',
      save: () => operations.push('save'),
      restore: () => operations.push('restore'),
      setTransform: () => undefined,
      clearRect: () => operations.push('clear'),
      fillRect: () => operations.push(`unknown:${String(context.fillStyle)}`),
      beginPath: () => undefined,
      moveTo: () => undefined,
      quadraticCurveTo: () => undefined,
      closePath: () => undefined,
      fill: () => operations.push(context.globalCompositeOperation),
    } as unknown as CanvasRenderingContext2D;

    new SceneGameFogMaskService().draw(
      context,
      64,
      64,
      width,
      height,
      16,
      64,
      visible,
      explored,
    );
    expect(operations).toContain('unknown:rgba(2, 6, 23, 1)');
    expect(operations.filter((value) => value === 'destination-out').length).toBe(2);
    expect(operations).toContain('source-over');
  });
});
