<script setup lang="ts">
import { computed } from 'vue';

import SettingsRow from '@/components/app/posts/editor/SettingsRow.vue';
import SettingsSection from '@/components/app/posts/editor/SettingsSection.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { useMetaErrors } from '@/composables/app/useMetaErrors';
import { filled } from '@/lib/helpers';
import {
    isMastodonVisibility,
    MASTODON_VISIBILITIES,
    mastodonVisibilityLabelKey,
} from '@/types/app/mastodon-visibility';

const props = withDefaults(
    defineProps<{
        meta?: Record<string, any>;
        disabled?: boolean;
        platformIndex?: number;
    }>(),
    { meta: () => ({}), disabled: false, platformIndex: 0 },
);

const emit = defineEmits<{ 'update:meta': [value: Record<string, any>] }>();

const metaError = useMetaErrors(() => props.platformIndex);
const storedVisibilityError = metaError('visibility');

const visibility = computed({
    get: (): string => props.meta.visibility ?? '',
    set: (value: string) =>
        emit('update:meta', { ...props.meta, visibility: value }),
});

const hasVisibility = computed(() => isMastodonVisibility(visibility.value));

const visibilityError = computed((): string | undefined => {
    if (hasVisibility.value) {
        return undefined;
    }

    return storedVisibilityError.value;
});

const visibilityInvalid = computed((): true | undefined => {
    if (filled(visibilityError.value)) {
        return true;
    }

    return undefined;
});

const visibilityLabelKey = computed((): string => {
    if (!isMastodonVisibility(visibility.value)) {
        return '';
    }

    return mastodonVisibilityLabelKey[visibility.value];
});

const contentWarning = computed({
    get: (): string => props.meta.spoiler_text ?? '',
    set: (value: string) =>
        emit('update:meta', {
            ...props.meta,
            spoiler_text: value.trim() ? value : null,
        }),
});
</script>

<template>
    <SettingsSection>
        <SettingsRow
            :label="$t('posts.form.mastodon.visibility.label')"
            :label-for="`mastodon-visibility-${platformIndex}`"
        >
            <Select v-model="visibility" :disabled="disabled">
                <SelectTrigger
                    :id="`mastodon-visibility-${platformIndex}`"
                    class="w-full"
                    data-testid="mastodon-visibility"
                    :aria-invalid="visibilityInvalid"
                >
                    <SelectValue v-if="hasVisibility">{{
                        $t(visibilityLabelKey)
                    }}</SelectValue>
                    <SelectValue v-else />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem
                        v-for="option in MASTODON_VISIBILITIES"
                        :key="option"
                        :value="option"
                        :data-testid="`mastodon-visibility-${option}`"
                        >{{ $t(mastodonVisibilityLabelKey[option]) }}</SelectItem
                    >
                </SelectContent>
            </Select>
            <InputError :message="visibilityError" />
        </SettingsRow>
        <SettingsRow>
            <template #label>
                <span data-single-line>{{
                    $t('posts.form.mastodon.content_warning')
                }}</span>
            </template>
            <Input
                :aria-label="$t('posts.form.mastodon.content_warning')"
                v-model="contentWarning"
                data-testid="mastodon-content-warning"
                :disabled="disabled"
                :placeholder="
                    $t('posts.form.mastodon.content_warning_placeholder')
                "
            />
        </SettingsRow>
    </SettingsSection>
</template>
