import { getActiveLanguage } from 'laravel-vue-i18n';

export const YOUTUBE_SUBTITLES_MAX_BYTES = 64 * 1024;

export const YOUTUBE_SUBTITLES_ACCEPT = '.srt,.vtt';

/** What `meta.subtitles` holds (`App\Support\Social\YouTubeSubtitles`). */
export interface YouTubeSubtitles {
    language: string;
    content: string;
    file_name?: string | null;
}

const LANGUAGE_CODES = [
    'af',
    'am',
    'ar',
    'az',
    'be',
    'bg',
    'bn',
    'bs',
    'ca',
    'cs',
    'da',
    'de',
    'el',
    'en',
    'en-GB',
    'en-US',
    'es',
    'es-419',
    'et',
    'eu',
    'fa',
    'fi',
    'fil',
    'fr',
    'fr-CA',
    'gl',
    'gu',
    'he',
    'hi',
    'hr',
    'hu',
    'hy',
    'id',
    'is',
    'it',
    'ja',
    'ka',
    'kk',
    'km',
    'kn',
    'ko',
    'ky',
    'lo',
    'lt',
    'lv',
    'mk',
    'ml',
    'mn',
    'mr',
    'ms',
    'my',
    'nb',
    'ne',
    'nl',
    'pa',
    'pl',
    'pt',
    'pt-BR',
    'ro',
    'ru',
    'si',
    'sk',
    'sl',
    'sq',
    'sr',
    'sv',
    'sw',
    'ta',
    'te',
    'th',
    'tr',
    'uk',
    'ur',
    'uz',
    'vi',
    'zh-Hans',
    'zh-Hant',
    'zu',
];

const FALLBACK_LANGUAGE = 'en';

export interface SubtitleLanguageOption {
    value: string;
    label: string;
}

/** The languages to choose from, named in the user's language; a code set through the API stays selectable. */
export const subtitleLanguageOptions = (
    selected: string,
): SubtitleLanguageOption[] => {
    const locale = getActiveLanguage();
    const names = new Intl.DisplayNames([locale], { type: 'language' });

    return [...new Set([...LANGUAGE_CODES, selected])]
        .map((value) => ({ value, label: names.of(value) ?? value }))
        .sort((first, second) =>
            first.label.localeCompare(second.label, locale),
        );
};

export const defaultSubtitleLanguage = (): string => {
    const locale = getActiveLanguage();

    return LANGUAGE_CODES.includes(locale) ? locale : FALLBACK_LANGUAGE;
};
