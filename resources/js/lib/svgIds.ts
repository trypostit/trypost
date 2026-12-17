import { filled } from '@/lib/helpers';

const URL_REFERENCE = /url\(#([^)]+)\)/g;

const scopedId = (id: string, scopedIds: Map<string, string>): string => {
    const scoped = scopedIds.get(id);

    if (filled(scoped)) {
        return scoped;
    }

    return id;
};

const scopedReference = (attribute: Attr, scopedIds: Map<string, string>): string => {
    const value = attribute.value;

    if (attribute.localName === 'href') {
        return `#${scopedId(value.slice(1), scopedIds)}`;
    }

    return value.replace(URL_REFERENCE, (_match, id: string) => `url(#${scopedId(id, scopedIds)})`);
};

/**
 * Prefixes the ids an inline SVG defines (gradients, clip paths) and every
 * reference to them. The brand logos ship fixed ids (`a`, `e`, …) that clash
 * between logos on one page, and the browser then fills one logo with another
 * logo's gradient. Running it again on the same element changes nothing.
 */
export const scopeSvgIds = (root: Element, prefix: string): void => {
    const scopedIds = new Map<string, string>();

    root.querySelectorAll('[id]').forEach((element) => {
        if (element.id.startsWith(`${prefix}-`)) {
            return;
        }

        scopedIds.set(element.id, `${prefix}-${element.id}`);
        element.id = `${prefix}-${element.id}`;
    });

    if (scopedIds.size === 0) {
        return;
    }

    root.querySelectorAll('*').forEach((element) => {
        Array.from(element.attributes).forEach((attribute) => {
            const scoped = scopedReference(attribute, scopedIds);

            if (scoped !== attribute.value) {
                attribute.value = scoped;
            }
        });
    });
};

const CLASS_SELECTOR = /\.(-?[A-Za-z_][\w-]*)/g;

/**
 * An inline SVG's `<style>` applies to the whole page, so a logo that ships
 * one (TikTok's `.cls-2{fill:#fe2c55}`) paints every other `.cls-2` on it.
 * Prefixes the classes its styles name, on the selectors and on the elements,
 * and drops the logo's own `<title>`, which would show its own tooltip and
 * repeat the label next to it. Running it again on the same element changes nothing.
 */
export const scopeSvgStyles = (root: Element, prefix: string): void => {
    root.querySelectorAll('svg title').forEach((title) => title.remove());

    const scopedClasses = new Map<string, string>();

    root.querySelectorAll('style').forEach((style) => {
        style.textContent = (style.textContent ?? '').replace(CLASS_SELECTOR, (match, name: string) => {
            if (name.startsWith(`${prefix}-`)) {
                return match;
            }

            scopedClasses.set(name, `${prefix}-${name}`);

            return `.${prefix}-${name}`;
        });
    });

    if (scopedClasses.size === 0) {
        return;
    }

    root.querySelectorAll('[class]').forEach((element) => {
        Array.from(element.classList).forEach((name) => {
            const scoped = scopedClasses.get(name);

            if (filled(scoped)) {
                element.classList.replace(name, scoped);
            }
        });
    });
};
