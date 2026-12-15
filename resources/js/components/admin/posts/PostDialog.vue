<script setup lang="ts">
import { computed } from 'vue';

import DetailList from '@/components/admin/shared/DetailList.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { channelDisplayName } from '@/lib/admin/channels';
import { joinFilled } from '@/lib/admin/format';
import { filled, transform } from '@/lib/helpers';
import { isVideo } from '@/lib/mediaType';
import type { AdminPost } from '@/types/admin/posts';
import type { AdminDetailRow } from '@/types/admin/shared';

const props = defineProps<{
    post: AdminPost | null;
    details: AdminDetailRow[];
    testIdPrefix: string;
}>();

const open = defineModel<boolean>('open', { default: false });

const platformLabel = computed((): string => {
    if (filled(props.post)) {
        return getPlatformLabel(props.post.platform);
    }

    return '';
});

const channelLabel = computed((): string => {
    if (filled(props.post)) {
        return channelDisplayName(props.post.channel_name, props.post.platform);
    }

    return '';
});

const subtitle = computed((): string => joinFilled([platformLabel.value, transform(props.post, (post) => post.workspace_name)]));

const hasContent = computed(() => filled(transform(props.post, (post) => post.content)));
const hasMedia = computed(() => filled(transform(props.post, (post) => post.media)));

const mediaItems = computed(() => {
    if (filled(props.post)) {
        return props.post.media.map((item, index) => ({
            key: index,
            url: item.url,
            isVideo: isVideo(item),
            label: `Open attachment ${index + 1} in a new tab`,
            missingLabel: `Attachment ${index + 1}: the file is gone`,
        }));
    }

    return [];
});
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="gap-0 p-0 sm:max-h-[min(720px,85dvh)] sm:max-w-2xl"
            :data-testid="`${testIdPrefix}-dialog`"
        >
            <div v-if="post" class="flex flex-col gap-6 overflow-y-auto p-6">
                <header class="flex items-center gap-3 pe-8">
                    <PlatformLogo :platform="post.platform" :size="36" />
                    <div class="grid min-w-0">
                        <DialogTitle class="truncate text-base font-semibold">
                            {{ channelLabel }}
                        </DialogTitle>
                        <DialogDescription class="truncate text-sm text-muted-foreground">
                            {{ subtitle }}
                        </DialogDescription>
                    </div>
                </header>

                <slot name="summary" />

                <section class="flex flex-col gap-2">
                    <p class="text-xs font-medium text-muted-foreground">Post</p>
                    <p
                        v-if="hasContent"
                        class="max-h-64 overflow-y-auto rounded-xl border border-border bg-muted/40 px-4 py-3 text-sm whitespace-pre-wrap text-foreground"
                        :data-testid="`${testIdPrefix}-content`"
                    >
                        {{ post.content }}
                    </p>
                    <p v-else class="text-sm text-muted-foreground">No text.</p>
                    <div v-if="hasMedia" class="grid grid-cols-3 gap-2 sm:grid-cols-4">
                        <template v-for="item in mediaItems" :key="item.key">
                            <a
                                v-if="filled(item.url)"
                                :href="item.url"
                                target="_blank"
                                rel="noopener noreferrer"
                                :aria-label="item.label"
                                class="aspect-square overflow-hidden rounded-lg border border-border bg-muted"
                            >
                                <video
                                    v-if="item.isVideo"
                                    :src="item.url"
                                    class="size-full object-cover"
                                    muted
                                    preload="metadata"
                                />
                                <img
                                    v-else
                                    :src="item.url"
                                    alt=""
                                    class="size-full object-cover"
                                    loading="lazy"
                                />
                            </a>
                            <span
                                v-else
                                class="flex aspect-square items-center justify-center rounded-lg border border-dashed border-border p-2 text-center text-xs text-muted-foreground"
                                >{{ item.missingLabel }}</span
                            >
                        </template>
                    </div>
                </section>

                <DetailList :rows="details" :test-id="`${testIdPrefix}-details`" />

                <slot name="footer" />
            </div>
        </DialogContent>
    </Dialog>
</template>
