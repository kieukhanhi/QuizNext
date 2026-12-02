<script setup lang="ts">
import { computed } from 'vue';
import { Primitive } from 'reka-ui';
import { cn } from '../../../lib/utils';
const props = withDefaults(defineProps<{ class?: string; disabled?: boolean }>(), { disabled: false });
const classes = computed(() => cn('inline-flex items-center justify-center rounded-md bg-primary px-4 py-2 text-sm font-medium text-primary-foreground focus-visible:outline-2 focus-visible:outline-offset-2 disabled:opacity-50 disabled:pointer-events-none', props.class));
</script>
<template>
    <Primitive as="button" type="button" :disabled="disabled" :class="classes"><slot /></Primitive>
</template>
