<script setup lang="ts">
import { computed } from 'vue';

import type { PreviewLink } from '@/types/app/preview-link';

type SegmentKind = 'text' | PreviewLink['kind'];

interface Segment {
    kind: SegmentKind;
    value: string;
}

const TOKEN =
    /(^|[^\p{L}\p{N}_])(https?:\/\/\S*[^\s.,!?;:)'"]|www\.\S*[^\s.,!?;:)'"]|[#@][\p{L}\p{N}_]+)/gu;

const props = withDefaults(
    defineProps<{
        text: string;
        overlay?: boolean;
        tone?: 'brand' | 'info';
        hostOnly?: boolean;
        tags?: 'link' | 'bare' | 'plain' | 'muted';
        links?: boolean;
        findLinks?: (text: string) => PreviewLink[];
    }>(),
    {
        overlay: false,
        tone: 'brand',
        hostOnly: false,
        tags: 'link',
        links: true,
        findLinks: undefined,
    },
);

const defaultLinks = (text: string): PreviewLink[] =>
    Array.from(text.matchAll(TOKEN), (match) => ({
        kind: /^[#@]/.test(match[2]) ? 'tag' : 'link',
        start: match.index + match[1].length,
        value: match[2],
    }));

const foundLinks = computed((): PreviewLink[] => {
    if (props.findLinks !== undefined) {
        return props.findLinks(props.text);
    }

    return defaultLinks(props.text);
});

const display = (kind: SegmentKind, value: string): string => {
    if (kind === 'link' && props.hostOnly) {
        return value.replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/$/, '');
    }

    if (kind === 'tag' && props.tags === 'bare' && value.startsWith('#')) {
        return value.slice(1);
    }

    return value;
};

const segments = computed((): Segment[] => {
    const result: Segment[] = [];
    let cursor = 0;

    for (const { kind, start, value } of foundLinks.value) {
        if (start > cursor) {
            result.push({ kind: 'text', value: props.text.slice(cursor, start) });
        }

        result.push({ kind, value: display(kind, value) });
        cursor = start + value.length;
    }

    if (cursor < props.text.length) {
        result.push({ kind: 'text', value: props.text.slice(cursor) });
    }

    return result;
});

const linkClass = computed((): string =>
    props.tone === 'info'
        ? 'text-info dark:text-info-text underline underline-offset-2'
        : 'text-primary-text underline underline-offset-2',
);

const segmentClass = (kind: SegmentKind): string => {
    if (kind === 'text') {
        return '';
    }

    if (props.overlay) {
        return kind === 'tag' ? 'font-semibold' : '';
    }

    if (kind === 'link' && !props.links) {
        return '';
    }

    if (kind === 'tag' && props.tags === 'plain') {
        return '';
    }

    if (kind === 'tag' && props.tags === 'muted') {
        return 'text-muted-foreground underline underline-offset-2';
    }

    return linkClass.value;
};
</script>

<template>
    <span class="break-words whitespace-pre-wrap"
        ><span
            v-for="(segment, index) in segments"
            :key="index"
            :class="segmentClass(segment.kind)"
            :data-testid="`preview-text-${segment.kind}`"
            >{{ segment.value }}</span
        ></span
    >
</template>
