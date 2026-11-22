import { SCENE_WATER_OBSTACLES } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_WATER_OBSTACLES';

/**
 * Общий GLSL для предметов в воде.
 *
 * Круги заданы в мировых координатах сцены, поэтому тело и поверхность
 * считают контакт по одним и тем же числам. Юниформы фиксированного размера
 * повторяют паттерн следа травы: неиспользуемые слоты отсекаются счётчиком.
 */
export function waterObstacleGlsl(): string {
  const settings = SCENE_WATER_OBSTACLES;
  const literal = (value: number): string => (Number.isInteger(value) ? `${value}.0` : `${value}`);

  return `
    uniform vec4 uObstacles[${settings.limit}];
    uniform float uObstacleCount;
    /** Единиц сцены на ипари: переводит настройки из ипари в координаты поля. */
    uniform float uObstacleScale;

    /** Ближайшая кромка: x — расстояние, y — фаза, zw — направление от центра. */
    vec4 waterObstacleAt(vec2 world) {
      float nearest = 1.0e6;
      float phase = 0.0;
      vec2 direction = vec2(1.0, 0.0);
      for (int i = 0; i < ${settings.limit}; i++) {
        if (float(i) >= uObstacleCount) break;
        vec4 rock = uObstacles[i];
        vec2 delta = world - rock.xy;
        float span = length(delta);
        float edgeDistance = span - rock.z;
        if (edgeDistance < nearest) {
          nearest = edgeDistance;
          phase = rock.w;
          direction = span > 0.001 ? delta / span : vec2(1.0, 0.0);
        }
      }
      return vec4(nearest, phase, direction);
    }

    /** Полоса у кромки предмета: снаружи, без пятна внутри силуэта. */
    float waterObstacleContact(float edgeDistance) {
      float width = uObstacleScale * ${literal(settings.foamWidthIpari)};
      return smoothstep(-width, 0.4 * width, edgeDistance) * (1.0 - smoothstep(0.0, width, edgeDistance));
    }

    /** Расходящаяся рябь: затухает от предмета и идёт по фазе наката. */
    float waterObstacleRipple(float edgeDistance, float phase, float time) {
      float fall = exp(-max(edgeDistance, 0.0) / (uObstacleScale * ${literal(settings.rippleDecayIpari)}));
      float frequency = ${literal(settings.rippleFreqIpari)} / uObstacleScale;
      return sin(edgeDistance * frequency - time * ${literal(settings.rippleSpeed)} + phase) * fall;
    }

    /** Наклон нормали от расходящейся ряби у предмета. */
    vec2 waterObstacleSlope(vec4 rock, float time) {
      return rock.zw * waterObstacleRipple(rock.x, rock.y, time) * ${literal(settings.rippleSlope)};
    }

    /** Мокрый мениск у основания: дно под водой чуть темнее. */
    vec3 waterObstacleShade(vec3 color, float contact) {
      return color * (1.0 - contact * ${literal(settings.wetShade)});
    }
  `;
}
