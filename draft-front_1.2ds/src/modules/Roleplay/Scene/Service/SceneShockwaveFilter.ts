import { Filter, GlProgram, UniformGroup, defaultFilterVert } from 'pixi.js';
import { SCENE_FX_WAVE } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_FX';

/**
 * Шоквейв: широкая полоса, в которой картинка сжимается и расходится от
 * центра, а каналы цвета разъезжаются в стороны.
 *
 * Идея та же, что у штатного ShockwaveFilter из `pixi-filters`: смещение
 * берётся не в тонком гребне, а в широкой полосе вокруг фронта волны, и
 * плавно гаснет к её краям. Сверху — хроматическое расхождение каналов и
 * слабый перелив, чтобы искажение читалось и без яркой вспышки.
 */
const FRAGMENT = `
in vec2 vTextureCoord;
out vec4 finalColor;

uniform sampler2D uTexture;
// highp обязателен: вершинный шейдер Pixi объявляет общие uniform'ы
// highp, и при mediump в фрагменте программа не линкуется.
uniform highp vec4 uInputSize;
uniform highp vec4 uOutputFrame;
// центр.xy в пикселях кадра, радиус и полуширина полосы.
uniform vec4 uWave;
// сила смещения, сжатие по Y, перелив, секунды волны.
uniform vec4 uWaveStyle;
// огибающая: общая прозрачность и доля хроматического расхождения.
uniform vec4 uWaveFade;

const float TAU = 6.28318530718;

vec3 iridescent(float hue) {
    vec3 violet = vec3(0.55, 0.28, 0.95);
    vec3 cyan = vec3(0.30, 0.80, 1.00);

    return mix(violet, cyan, 0.5 + 0.5 * sin(TAU * hue));
}

float ring(float dist, float radius, float width) {
    return exp(-pow((dist - radius) / width, 2.0));
}

void main(void) {
    vec2 framePx = vTextureCoord / uInputSize.zw;
    vec2 center = uWave.xy - uOutputFrame.xy;
    vec2 delta = framePx - center;
    // Волна лежит на полу, поэтому по Y она сжата; расстояние считаем в
    // этом же сжатом пространстве, иначе фронт выглядел бы кругом в воздухе.
    vec2 shaped = vec2(delta.x, delta.y / uWaveStyle.y);
    float dist = length(shaped);
    float radius = max(uWave.z, 1.0);
    float width = max(uWave.w, 1.0);
    // Основная полоса и слабый внутренний след — волна не одиночная нить.
    float bands = clamp(ring(dist, radius, width) + 0.55 * ring(dist, radius * 0.55, width * 1.6), 0.0, 1.0);

    float fade = uWaveFade.x;
    float strength = uWaveStyle.x * bands;
    float chroma = strength * uWaveFade.y;
    vec2 dir = dist > 0.0001 ? delta / max(length(delta), 0.0001) : vec2(0.0);
    vec2 texel = uInputSize.zw;
    // Тянем отсчёт к центру: картинка на фронте раздаётся от кастера.
    vec2 sampleUv = vTextureCoord - dir * strength * texel;
    vec4 color = texture(uTexture, sampleUv);
    // Каналы смещаются по-разному: на гребне появляется цветная кайма.
    color.r = texture(uTexture, vTextureCoord - dir * (strength + chroma) * texel).r;
    color.b = texture(uTexture, vTextureCoord - dir * (strength - chroma) * texel).b;

    float angle = atan(shaped.y, shaped.x);
    float hue = angle / TAU + dist / radius * 0.35 + uWaveStyle.w * ${SCENE_FX_WAVE.hueSpeed.toFixed(4)};
    color.rgb += iridescent(hue) * bands * uWaveStyle.z * fade;
    finalColor = color;
}
`;

/**
 * Волна искажения: гнёт картинку под собой и добавляет перелив.
 *
 * Фильтр вешается на сцену, поэтому гнутся и пол, и фигуры. Точка центра
 * и радиус задаются в экранных пикселях; рендерер пересчитывает их каждый
 * кадр, чтобы волна не отрывалась от кастера при движении камеры.
 */
export class SceneShockwaveFilter extends Filter {
  private readonly waveUniforms: UniformGroup;

  constructor() {
    const waveUniforms = new UniformGroup({
      uWave: { value: new Float32Array([0, 0, 0, 0]), type: 'vec4<f32>' },
      uWaveStyle: {
        value: new Float32Array([0, SCENE_FX_WAVE.aspect, SCENE_FX_WAVE.iridescence, 0]),
        type: 'vec4<f32>',
      },
      uWaveFade: { value: new Float32Array([0, SCENE_FX_WAVE.chromatic, 0, 0]), type: 'vec4<f32>' },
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
   * @param width Полуширина полосы искажения в экранных пикселях.
   * @param strength Сила смещения на гребне в экранных пикселях.
   * @param seconds Время волны, секунды.
   * @param fade Огибающая волны: 0 в начале и в конце, 1 на пике.
   */
  update(
    centerX: number,
    centerY: number,
    radius: number,
    width: number,
    strength: number,
    seconds: number,
    fade: number,
  ): void {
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
    const envelope = this.waveUniforms.uniforms.uWaveFade;
    if (envelope instanceof Float32Array) {
      envelope[0] = fade;
    }
    this.waveUniforms.update();
  }
}
