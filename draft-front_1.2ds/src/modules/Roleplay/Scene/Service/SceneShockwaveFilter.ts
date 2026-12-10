import { Filter, GlProgram, UniformGroup, defaultFilterVert } from 'pixi.js';
import { SCENE_FX_WAVE } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';

const FRAGMENT = `
in vec2 vTextureCoord;
out vec4 finalColor;

uniform sampler2D uTexture;
// highp обязателен: вершинный шейдер Pixi объявляет общие uniform'ы
// highp, и при mediump в фрагменте программа не линкуется.
uniform highp vec4 uInputSize;
uniform highp vec4 uOutputFrame;
uniform vec4 uWave;
uniform vec4 uWaveStyle;

const float TAU = 6.28318530718;

vec3 iridescent(float hue) {
    vec3 violet = vec3(0.62, 0.32, 0.95);
    vec3 cyan = vec3(0.35, 0.78, 0.98);
    float mixValue = 0.5 + 0.5 * sin(TAU * hue);

    return mix(violet, cyan, mixValue);
}

float band(float dist, float radius, float width) {
    return smoothstep(radius - width, radius, dist) * (1.0 - smoothstep(radius, radius + width, dist));
}

void main(void) {
    vec2 framePx = vTextureCoord / uInputSize.zw;
    vec2 center = uWave.xy - uOutputFrame.xy;
    vec2 delta = framePx - center;
    vec2 ellipse = vec2(delta.x, delta.y / uWaveStyle.y);
    float dist = length(ellipse);
    float radius = max(uWave.z, 1.0);
    float width = max(uWave.w, 1.0);
    float ring = band(dist, radius, width) + 0.45 * band(dist, radius * 0.62, width * 0.8);
    ring = clamp(ring, 0.0, 1.0);
    float falloff = 1.0 - smoothstep(radius * 0.75, radius * 1.15, dist);
    float strength = uWaveStyle.x * ring * falloff;
    vec2 direction = dist > 0.0001 ? delta / max(length(delta), 0.0001) : vec2(0.0);
    vec4 color = texture(uTexture, vTextureCoord + direction * strength * uInputSize.zw);
    float angle = atan(delta.y, delta.x);
    float hue = angle / TAU + dist / radius * 0.35 + uWaveStyle.w * ${SCENE_FX_WAVE.hueSpeed.toFixed(4)};
    color.rgb += iridescent(hue) * ring * uWaveStyle.z * falloff;
    finalColor = color;
}
`;

/**
 * Волна искажения: гнёт картинку под собой и добавляет перелив.
 *
 * Фильтр вешается на мир сцены, поэтому гнутся и пол, и фигуры. Точка центра
 * и радиус задаются в экранных пикселях; рендерер пересчитывает их каждый
 * кадр, чтобы волна не отрывалась от кастера при движении камеры.
 */
export class SceneShockwaveFilter extends Filter {
  private readonly waveUniforms: UniformGroup;

  constructor() {
    const waveUniforms = new UniformGroup({
      uWave: { value: new Float32Array([0, 0, 0, 0]), type: 'vec4<f32>' },
      uWaveStyle: {
        value: new Float32Array([SCENE_FX_WAVE.strengthPx, SCENE_FX_WAVE.aspect, SCENE_FX_WAVE.iridescence, 0]),
        type: 'vec4<f32>',
      },
    });
    super({
      glProgram: GlProgram.from({ vertex: defaultFilterVert, fragment: FRAGMENT }),
      resources: { waveUniforms },
    });
    this.waveUniforms = waveUniforms;
  }

  /**
   * Обновляет центр, радиус и фазу волны.
   *
   * @param centerX Центр в экранных пикселях.
   * @param centerY Центр в экранных пикселях.
   * @param radius Радиус в экранных пикселях.
   * @param width Ширина гребня в экранных пикселях.
   * @param strength Сила смещения в экранных пикселях.
   * @param seconds Время волны, секунды.
   */
  update(centerX: number, centerY: number, radius: number, width: number, strength: number, seconds: number): void {
    const wave = this.waveUniforms.uniforms.uWave;
    if (wave instanceof Float32Array) {
      wave[0] = centerX;
      wave[1] = centerY;
      wave[2] = radius;
      wave[3] = width;
    }
    const style = this.waveUniforms.uniforms.uWaveStyle;
    if (style instanceof Float32Array) {
      style[0] = strength;
      style[3] = seconds;
    }
    this.waveUniforms.update();
  }
}
