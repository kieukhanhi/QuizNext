<script setup lang="ts">
withDefaults(defineProps<{tone?:'neutral'|'success'|'warning'|'danger'|'info'}>(),{tone:'neutral'});
</script>
<template><span :class="['qn-badge',tone]"><span aria-hidden="true" class="size-1.5 rounded-full bg-current"/><slot/></span></template>