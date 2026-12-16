const URL_REFERENCE = /url\(#([^)]+)\)/g;

const scopedReference = (attribute: Attr, scopedIds: Map<string, string>): string => {
    const value = attribute.value;

    if (attribute.localName === 'href') {
        return `#${scopedIds.get(value.slice(1)) ?? value.slice(1)}`;
    }

    return value.replace(URL_REFERENCE, (_match, id: string) => `url(#${scopedIds.get(id) ?? id})`);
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
