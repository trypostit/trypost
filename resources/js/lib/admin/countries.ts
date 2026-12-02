const COUNTRY_CODE = /^[A-Z]{2}$/;

const REGIONAL_INDICATOR_A = 0x1f1e6;

const LETTER_A = 'A'.charCodeAt(0);

const regionNames = new Intl.DisplayNames(['en'], { type: 'region' });

const countryFlag = (code: string): string =>
    String.fromCodePoint(...[...code].map((letter) => REGIONAL_INDICATOR_A + letter.charCodeAt(0) - LETTER_A));

const countryName = (code: string): string => {
    const name = regionNames.of(code);

    if (name === undefined) {
        return code;
    }

    return name;
};

export const countryLabel = (code: string): string => {
    if (!COUNTRY_CODE.test(code)) {
        return code;
    }

    return `${countryFlag(code)} ${countryName(code)}`;
};
