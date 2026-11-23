import { describe, expect, it } from 'vitest';
import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import type { SceneShape } from '@/modules/Roleplay/Scene/Dto/SceneShape';
import { SceneCurveService } from '@/modules/Roleplay/Scene/Service/SceneCurveService';
import { SceneRibbonService } from '@/modules/Roleplay/Scene/Service/SceneRibbonService';
import { SceneWaterService } from '@/modules/Roleplay/Scene/Service/SceneWaterService';

interface RibbonWaterGeometry {
  positions: Float32Array;
  along: Float32Array;
  across: Float32Array;
  indices: Uint32Array;
}

const curves = new SceneCurveService();
const ribbons = new SceneRibbonService(curves);
const water = new SceneWaterService({} as never);
const geometryOf = (
  water as unknown as {
    ribbonGeometry(shape: SceneShape, zoom: number, expand: number, endPads: [number, number]): RibbonWaterGeometry;
  }
).ribbonGeometry.bind(water);

describe('SceneWaterService ribbon geometry', () => {
  it('берёт поперечную координату по фактическому выносу кромки, а не по полуширине', () => {
    // Дуга радиусом 50 при полуширине 75: внутренний край ограничен
    // кривизной, и полная полуширина к нему уже не относится.
    const radius = 50;
    const width = 150;
    const expand = 25;
    const points: ScenePoint[] = [];
    const widths: number[] = [];
    const steps = 64;
    for (let index = 0; index <= steps; index += 1) {
      const angle = (Math.PI / 2) * (index / steps);
      points.push([radius * Math.cos(angle), radius * Math.sin(angle)]);
      widths.push(width);
    }
    const shape: SceneShape = { type: 'path', points, widths };
    const geometry = geometryOf(shape, 0.8, expand, [0, 0]);
    const ribbon = ribbons.geometry(points, [], widths, 0.5);

    // Инвариант: `across` — это расстояние от кромки до осевой в мире.
    // Совпадение масштаба важно шейдеру: по этой координате считаются волны,
    // каустика и профиль течения, и ошибка на изгибе даёт поперечные полосы.
    for (let index = 0; index < ribbon.center.length; index += 1) {
      const center = ribbon.center[index];
      for (const side of [0, 1]) {
        const vertex = index * 2 + side;
        const offset = Math.hypot(
          geometry.positions[vertex * 2] - center[0],
          geometry.positions[vertex * 2 + 1] - center[1],
        );
        expect(Math.abs(geometry.across[vertex])).toBeCloseTo(offset, 4);
      }
    }

    const middle = Math.floor(ribbon.center.length / 2);
    const inner = Math.abs(geometry.across[middle * 2]);
    const outer = Math.abs(geometry.across[middle * 2 + 1]);
    // Полуширина плюс запас — 100. Внутренний край ближе: иначе узор воды
    // сжимался бы вдвое на внутренней половине поворота.
    expect(outer).toBeGreaterThan(width / 2 + expand - 1);
    expect(inner).toBeLessThan(width / 2);
  });

  it('держит длину по осевой одинаковой для обоих берегов', () => {
    const points: ScenePoint[] = [
      [0, 0],
      [40, 0],
      [40, 60],
    ];
    const widths = [200, 200, 200];
    const geometry = geometryOf({ type: 'path', points, widths }, 0.8, 0, [0, 0]);

    for (let index = 0; index < geometry.along.length; index += 2) {
      expect(geometry.along[index]).toBeCloseTo(geometry.along[index + 1], 6);
    }
  });
});
