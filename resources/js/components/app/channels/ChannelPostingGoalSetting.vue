<script setup lang="ts">
import PostingGoalField from '@/components/app/channels/PostingGoalField.vue';

const goal = defineModel<number>({ required: true });
</script>

<template>
    <section
        class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
    >
        <div class="min-w-0">
            <h2 class="text-base leading-5 font-emphasis text-foreground">
                {{ $t('channels.settings_page.goal_title') }}
            </h2>
            <p class="text-sm text-muted-foreground">
                {{ $t('channels.settings_page.goal_description') }}
            </p>
        </div>
        <PostingGoalField
            v-model="goal"
            test-id-prefix="channel-goal"
            class="shrink-0 self-start md:self-auto"
        />
    </section>
</template>
