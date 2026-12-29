export type Translate = (
    key: string,
    replacements?: Record<string, string>,
) => string;

export type TranslateChoice = (
    key: string,
    count: number,
    replacements?: Record<string, string>,
) => string;
