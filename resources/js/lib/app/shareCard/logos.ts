import { createVNode, render } from 'vue';

import { getPlatformLogo, getPlatformLogoAspect, getPlatformLogoTile, WHITE_MARK_CSS } from '@/composables/usePlatformLogo';
import { filled } from '@/lib/helpers';

/** The logo's width in the image; its height follows the logo's own shape. */
const LOGO_PIXELS = 256;

const logoUrls = new Map<string, string>();

const logoAttributes = (platform: string): Record<string, string | number> => {
    const size = { width: LOGO_PIXELS, height: Math.round(LOGO_PIXELS / getPlatformLogoAspect(platform)) };
    const viewBox = getPlatformLogoTile(platform).viewBox;

    if (!filled(viewBox)) {
        return size;
    }

    return { ...size, viewBox };
};

/** A one-color mark turns white on its tile, as `PlatformLogo` turns it with a class. */
const whiteMarkStyle = (platform: string, svg: Element): void => {
    const mark = getPlatformLogoTile(platform).whiteMark;

    if (!filled(mark)) {
        return;
    }

    const style = document.createElementNS('http://www.w3.org/2000/svg', 'style');
    style.textContent = WHITE_MARK_CSS[mark];
    svg.prepend(style);
};

/**
 * The network's logo as an image the canvas can draw, rendered from the same
 * component the page draws. `XMLSerializer` declares the `xlink` namespace some
 * logos use, which `innerHTML` leaves out and the image would not load without.
 */
export const platformLogoUrl = (platform: string): string => {
    const cached = logoUrls.get(platform);

    if (filled(cached)) {
        return cached;
    }

    const container = document.createElement('div');

    render(createVNode(getPlatformLogo(platform), logoAttributes(platform)), container);

    const svg = container.firstElementChild;

    if (filled(svg)) {
        whiteMarkStyle(platform, svg);
    }

    const markup = svg ? new XMLSerializer().serializeToString(svg) : '';
    const url = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(markup)}`;

    render(null, container);
    logoUrls.set(platform, url);

    return url;
};
