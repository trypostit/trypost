import Canva from '@thesvg/vue/canva';
import Giphy from '@thesvg/vue/giphy';
import GoogleDrive from '@thesvg/vue/google-drive-2026';
import GooglePhotos from '@thesvg/vue/google-photos';
import Unsplash from '@thesvg/vue/unsplash';
import type { Component } from 'vue';

import type { MediaSourceOption } from '@/types';

export type MediaSourceKey = MediaSourceOption['source'];

/** Unsplash's one-color mark is drawn in the text color, so it follows the theme. */
export const mediaSourceLogos: Record<MediaSourceKey, { logo: Component; logoClass?: string }> = {
    canva: { logo: Canva },
    giphy: { logo: Giphy },
    google_drive: { logo: GoogleDrive },
    google_photos: { logo: GooglePhotos },
    unsplash: { logo: Unsplash, logoClass: 'fill-current' },
};
