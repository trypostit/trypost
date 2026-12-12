<script setup lang="ts">
import type { MaskaDetail, MaskInputOptions } from 'maska';
import { vMaska } from 'maska/vue';
import { computed } from 'vue';

import {
    InputGroup,
    InputGroupAddon,
    InputGroupText,
} from '@/components/ui/input-group';

defineOptions({ inheritAttrs: false });

const props = withDefaults(defineProps<{ decimalPlaces?: number }>(), {
    decimalPlaces: 0,
});

const amount = defineModel<string>({ default: '' });

const updateAmount = (detail: MaskaDetail): void => {
    amount.value = detail.unmasked;
};

const dollarMask = computed(
    (): MaskInputOptions => ({
        number: { locale: 'en', fraction: props.decimalPlaces, unsigned: true },
        onMaska: updateAmount,
    }),
);

const inputMode = computed((): 'numeric' | 'decimal' => {
    if (props.decimalPlaces > 0) {
        return 'decimal';
    }

    return 'numeric';
});
</script>

<template>
    <InputGroup>
        <InputGroupAddon>
            <InputGroupText>$</InputGroupText>
        </InputGroupAddon>
        <input
            v-bind="$attrs"
            v-maska="dollarMask"
            :value="amount"
            type="text"
            :inputmode="inputMode"
            data-slot="input-group-control"
            class="h-full w-full min-w-0 flex-1 bg-transparent pe-2 text-sm text-foreground tabular-nums outline-none placeholder:text-subtle-foreground disabled:cursor-not-allowed disabled:opacity-50"
        />
    </InputGroup>
</template>
