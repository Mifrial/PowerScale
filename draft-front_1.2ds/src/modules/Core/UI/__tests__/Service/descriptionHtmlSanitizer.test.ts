import { describe, expect, it } from 'vitest';
import { DescriptionHtmlSanitizerService } from '@/modules/Core/UI/Service/DescriptionHtmlSanitizerService';

const sanitizer = new DescriptionHtmlSanitizerService();

describe('DescriptionHtmlSanitizerService', () => {
  it('сохраняет форматирование, блоки примеров, таблицы и ссылки на правила', () => {
    const clean = sanitizer.sanitize(
      '<p><strong>Сила</strong> <em>важна</em></p><aside class="description-example">Пример</aside><table><tr><td>1</td></tr></table><a data-rule-code="acrobatics">Акробатика</a>',
    );

    expect(clean).toContain('<strong>Сила</strong>');
    expect(clean).toContain('<em>важна</em>');
    expect(clean).toContain('class="description-example"');
    expect(clean).toContain('<table>');
    expect(clean).toContain('data-rule-code="acrobatics"');
  });

  it('сохраняет разворачиваемый блок и вырезает обработчики и script', () => {
    const clean = sanitizer.sanitize(
      '<details class="description-expanded-block"><summary class="description-expanded-block__header"><span class="description-expanded-block__title">Контроль</span><span class="description-expanded-block__difficulty">Базовая Сложность: {2|1}</span></summary><div class="description-expanded-block__body"><p onclick="alert(1)">Текст</p><script>alert(1)</script></div></details>',
    );

    expect(clean).toContain('<details class="description-expanded-block">');
    expect(clean).toContain('<summary');
    expect(clean).toContain('description-expanded-block__title');
    expect(clean).toContain('description-expanded-block__difficulty');
    expect(clean).toContain('<div class="description-expanded-block__body">');
    expect(clean).not.toContain('onclick');
    expect(clean).not.toContain('<script');
  });

  it('удаляет опасные элементы, обработчики событий и внешнюю навигацию', () => {
    const clean = sanitizer.sanitize(
      '<script>alert(1)</script><p onclick="alert(1)">Текст</p><a href="javascript:alert(1)">Опасно</a>',
    );

    expect(clean).not.toContain('<script');
    expect(clean).not.toContain('onclick');
    expect(clean).not.toContain('javascript:');
  });

  it('сохраняет inline-атрибуты заметки и теги редактора', () => {
    const clean = sanitizer.sanitize(
      '<h1>Заголовок</h1><p><s>старое</s> <code>код</code></p><hr><span data-inline-type="character" data-inline-value="3" data-inline-label="Гаррик">Гаррик</span>',
    );

    expect(clean).toContain('<h1>Заголовок</h1>');
    expect(clean).toContain('<s>старое</s>');
    expect(clean).toContain('<code>код</code>');
    expect(clean).toContain('<hr>');
    expect(clean).toContain('data-inline-type="character"');
    expect(clean).toContain('data-inline-value="3"');
    expect(clean).toContain('data-inline-label="Гаррик"');
  });

  it('сохраняет ссылку на статью кодекса', () => {
    const clean = sanitizer.sanitize('<p><a data-lore-code="old-capital">Старая столица</a></p>');

    expect(clean).toContain('data-lore-code="old-capital"');
    expect(clean).not.toContain('href');
  });

  it('снимает посторонние data-атрибуты', () => {
    const clean = sanitizer.sanitize('<span data-inline-type="character" data-evil="1">Текст</span>');

    expect(clean).toContain('data-inline-type="character"');
    expect(clean).not.toContain('data-evil');
  });

  it('сохраняет безопасные href только на теге a', () => {
    const clean = sanitizer.sanitize(
      '<p><a href="/cards/rules?ruleset=dki#section-5">1</a> <a href="#section-5">2</a> ' +
        '<a href="https://example.test">3</a> <a href="mailto:a@example.test">4</a> ' +
        '<a href="tel:+100">5</a> <span href="https://example.test">6</span></p>',
    );

    expect(clean).toContain('href="/cards/rules?ruleset=dki#section-5"');
    expect(clean).toContain('href="#section-5"');
    expect(clean).toContain('href="https://example.test"');
    expect(clean).toContain('href="mailto:a@example.test"');
    expect(clean).toContain('href="tel:+100"');
    expect(clean).toContain('>6</span>');
    expect(clean).not.toContain('<span href');
  });

  it('режет javascript:data:vbscript:, обфускации и //evil, снимает target/rel/style/id/name, on* и iframe', () => {
    const clean = sanitizer.sanitize(
      '<a href="javascript:alert(1)">1</a><a href="JaVaScRiPt:alert(1)">2</a>' +
        '<a href="java&#x09;script:alert(1)">3</a><a href="&#106;avascript:alert(1)">4</a>' +
        '<a href="data:text/html,<script>alert(1)</script>">5</a><a href="vbscript:msgbox(1)">6</a>' +
        '<a href="//evil.test">7</a><a href="file:///etc/passwd">8</a>' +
        '<a href="https://ok.test" target="_blank" rel="noopener" style="color:red" id="x" name="y">9</a>' +
        '<p onclick="evil()" onerror="evil()">Текст</p><iframe src="https://evil.test">Кадр</iframe>' +
        '<span href="javascript:alert(1)">10</span>',
    );

    expect(clean).not.toContain('javascript');
    expect(clean).not.toContain('vbscript');
    expect(clean).not.toContain('data:text');
    expect(clean).not.toContain('evil.test');
    expect(clean).not.toContain('file:');
    expect(clean).not.toContain('<iframe');
    expect(clean).not.toContain('Кадр');
    expect(clean).not.toContain('onclick');
    expect(clean).not.toContain('onerror');
    expect(clean).not.toContain('target=');
    expect(clean).not.toContain('rel=');
    expect(clean).not.toContain('style=');
    expect(clean).not.toContain('id="x"');
    expect(clean).not.toContain('name="y"');
    expect(clean).toContain('href="https://ok.test"');
    expect(clean).toContain('Текст');
    expect(clean).toContain('>10</span>');
  });
});
