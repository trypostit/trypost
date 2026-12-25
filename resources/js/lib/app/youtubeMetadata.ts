import { characterCount, trimText } from '@/lib/app/characters';
import { blank, isString } from '@/lib/helpers';
import type { PublishConfig } from '@/types/platform';

export const YOUTUBE_TAGS_MAX = 500;
const YOUTUBE_TAG_MAX = 100;

export const youtubeTagsLength = (tags: string[]): number => {
    let length = Math.max(0, tags.length - 1);

    for (const value of tags) {
        const tag = trimText(value);
        length += characterCount(tag);
        if (tag.includes(' ')) {
            length += 2;
        }
    }

    return length;
};

export const getYouTubeTagsIssue = (tags: unknown): string | null => {
    if (tags === undefined) {
        return null;
    }

    if (!Array.isArray(tags)) {
        return 'posts.form.youtube.tags_invalid';
    }

    const keywords: string[] = [];
    for (const tag of tags) {
        if (!isString(tag)) {
            return 'posts.form.youtube.tags_invalid';
        }
        const keyword = trimText(tag);
        if (
            blank(keyword) ||
            /[\r\n]/.test(keyword) ||
            keyword.includes('\0')
        ) {
            return 'posts.form.youtube.tags_invalid';
        }
        keywords.push(keyword);
    }

    if (youtubeTagsLength(keywords) > YOUTUBE_TAGS_MAX) {
        return 'posts.form.youtube.tags_max';
    }

    const seen = new Set<string>();

    for (const tag of keywords) {
        const length = characterCount(tag);
        if (length > YOUTUBE_TAG_MAX) {
            return 'posts.form.youtube.tag_max';
        }
        if (length === 1 && tag.charCodeAt(0) <= 255) {
            return 'posts.form.youtube.tag_short';
        }

        const key = tag.toLowerCase();
        if (seen.has(key)) {
            return 'posts.form.youtube.tags_duplicate';
        }
        seen.add(key);
    }

    return null;
};

export const getYouTubeLanguageIssue = (
    language: unknown,
    config?: PublishConfig | null,
): string | null => {
    if (language === undefined || language === null) {
        return null;
    }
    if (config?.languageOptions?.some((option) => option.value === language)) {
        return null;
    }
    return 'posts.form.youtube.language_invalid';
};
