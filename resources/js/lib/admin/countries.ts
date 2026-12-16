import { filled, transform } from '@/lib/helpers';

/** A flag emoji is its country code spelled in regional indicator letters: 🇦 (U+1F1E6) stands for A. */
const REGIONAL_INDICATOR_OFFSET = 0x1f1e6 - 'A'.charCodeAt(0);

const regionNames = new Intl.DisplayNames(['en'], { type: 'region' });

export const countryFlag = (code: string | null): string => {
    if (filled(code)) {
        return String.fromCodePoint(...[...code].map((letter) => letter.charCodeAt(0) + REGIONAL_INDICATOR_OFFSET));
    }

    return '';
};

export const countryName = (code: string | null): string => {
    if (filled(code)) {
        return transform(regionNames.of(code), String, code);
    }

    return 'Unknown';
};
