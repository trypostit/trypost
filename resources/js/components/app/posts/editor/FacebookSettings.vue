<script setup lang="ts">
import { computed } from 'vue';

import AiGeneratedRow from '@/components/app/posts/editor/AiGeneratedRow.vue';
import { isImage } from '@/lib/mediaType';
import { ContentType } from '@/types/app/content-type';
import type { MediaItem } from '@/types/app/media';

const props = withDefaults(
    defineProps<{
        contentType: string;
        media: MediaItem[];
        meta?: Record<string, any>;
        disabled?: boolean;
    }>(),
    { meta: () => ({}), disabled: false },
);

const emit = defineEmits<{ 'update:meta': [value: Record<string, any>] }>();

const isPhotoStory = computed((): boolean => {
    if (props.contentType !== ContentType.FacebookStory) {
        return false;
    }

    return isImage(props.media[0]);
});

const aiDisabled = computed((): boolean => {
    if (isPhotoStory.value) {
        return true;
    }

    return props.disabled;
});

const aiGenerated = computed({
    get: (): boolean => {
        if (isPhotoStory.value) {
            return false;
        }

        return props.meta.is_ai_generated === true;
    },
    set: (value: boolean) =>
        emit('update:meta', { ...props.meta, is_ai_generated: value }),
});
</script>

<template>
    <AiGeneratedRow
        v-model="aiGenerated"
        test-id="facebook-ai-generated"
        :disabled="aiDisabled"
    >
        <p
            v-if="isPhotoStory"
            class="text-xs text-muted-foreground"
            data-testid="facebook-ai-generated-unavailable"
        >
            {{ $t('posts.form.ai_generated.facebook_photo_story') }}
        </p>
    </AiGeneratedRow>
</template>
