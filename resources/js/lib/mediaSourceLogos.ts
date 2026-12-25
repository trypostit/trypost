import { IconCloud } from '@tabler/icons-vue';
import Canva from '@thesvg/vue/canva';
import Giphy from '@thesvg/vue/giphy';
import GoogleDrive from '@thesvg/vue/google-drive-2026';
import GooglePhotos from '@thesvg/vue/google-photos';
import Unsplash from '@thesvg/vue/unsplash';

import type { MediaSourceOption } from '@/types';
import type { BrandLogo } from '@/types/brand-logo';

export const mediaSourceLogos: Record<MediaSourceOption['source'], BrandLogo> = {
    canva: { logo: Canva },
    giphy: { logo: Giphy },
    google_drive: { logo: GoogleDrive },
    google_photos: { logo: GooglePhotos },
    unsplash: { logo: Unsplash, logoClass: 'fill-current' },
    webdav: { logo: IconCloud },
};
