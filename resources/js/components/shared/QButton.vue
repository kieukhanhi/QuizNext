<script setup lang="ts">
withDefaults(defineProps<{variant?:'primary'|'secondary'|'ghost'|'danger';type?:'button'|'submit'|'reset';disabled?:boolean}>(),{variant:'primary',type:'button',disabled:false});
</script>
<template><button :type="type" :disabled="disabled" :class="['qn-button',variant==='primary'?'':variant]"><slot/></button></template>