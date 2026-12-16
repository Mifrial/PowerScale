import DOMPurify from 'dompurify';
import { DESCRIPTION_HTML_CONFIG } from '@/modules/Core/UI/Constant/Description/DESCRIPTION_HTML_CONFIG';
import { DESCRIPTION_NON_URI_ATTRIBUTES } from '@/modules/Core/UI/Constant/Description/DESCRIPTION_NON_URI_ATTRIBUTES';
import { descriptionHrefPolicyService } from '@/modules/Core/UI/Service/Instance/descriptionHrefPolicyService';

const nonUriAttributes = new Set<string>(DESCRIPTION_NON_URI_ATTRIBUTES);
let hooksInstalled = false;

function installSanitizerHooks(): void {
  if (hooksInstalled) return;
  hooksInstalled = true;
  DOMPurify.addHook('uponSanitizeAttribute', (_node, data) => {
    const name = data.attrName.toLowerCase();
    if (!nonUriAttributes.has(name)) return;
    const value = data.attrValue.trim();
    if (value === '') {
      data.keepAttr = false;

      return;
    }
    if ((name === 'colspan' || name === 'rowspan') && !/^[1-9][0-9]*$/.test(value)) {
      data.keepAttr = false;

      return;
    }
    data.forceKeepAttr = true;
  });
  DOMPurify.addHook('afterSanitizeAttributes', (node) => {
    if (!(node instanceof Element)) return;
    const tagName = node.tagName.toLowerCase();
    for (const name of ['target', 'rel', 'style', 'id', 'name']) {
      node.removeAttribute(name);
    }
    const href = node.getAttribute('href');
    if (href !== null && (tagName !== 'a' || !descriptionHrefPolicyService.isSafeHref(href))) {
      node.removeAttribute('href');
    }
  });
}

export class DescriptionHtmlSanitizerService {
  sanitize(description: string): string {
    installSanitizerHooks();

    return DOMPurify.sanitize(description, DESCRIPTION_HTML_CONFIG);
  }
}
