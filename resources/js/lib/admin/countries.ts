import { filled } from '@/lib/helpers';

const COUNTRY_CODE = /^[A-Z]{2}$/;

const REGIONAL_INDICATOR_A = 0x1f1e6;

const LETTER_A = 'A'.charCodeAt(0);

const regionNames = new Intl.DisplayNames(['en'], { type: 'region', fallback: 'code' });

const isCountryCode = (value: string): boolean => COUNTRY_CODE.test(value);

export const countryFlag = (code: string): string => {
    if (!isCountryCode(code)) {
        return '';
    }

    return String.fromCodePoint(...[...code].map((letter) => REGIONAL_INDICATOR_A + letter.charCodeAt(0) - LETTER_A));
};

export const countryName = (code: string): string => {
    if (!isCountryCode(code)) {
        return code;
    }

    const name = regionNames.of(code);

    if (filled(name)) {
        return name;
    }

    return code;
};
