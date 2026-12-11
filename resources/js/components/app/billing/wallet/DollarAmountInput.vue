<script setup lang="ts">
import type { MaskaDetail, MaskInputOptions } from 'maska';
import { vMaska } from 'maska/vue';

import {
    InputGroup,
    InputGroupAddon,
    InputGroupText,
} from '@/components/ui/input-group';

defineOptions({ inheritAttrs: false });

const amount = defineModel<string>({ default: '' });

const updateAmount = (detail: MaskaDetail): void => {
    amount.value = detail.unmasked;
};

const wholeDollars: MaskInputOptions = {
    number: { locale: 'en', fraction: 0, unsigned: true },
    onMaska: updateAmount,
};
</script>

<template>
    <InputGroup>
        <InputGroupAddon>
            <InputGroupText>$</InputGroupText>
        </InputGroupAddon>
        <input
            v-bind="$attrs"
            v-maska="wholeDollars"
            :value="amount"
            type="text"
            inputmode="numeric"
            data-slot="input-group-control"
            class="h-full w-full min-w-0 flex-1 bg-transparent pe-2 text-sm text-foreground tabular-nums outline-none placeholder:text-subtle-foreground disabled:cursor-not-allowed disabled:opacity-50"
        />
    </InputGroup>
</template>
