<script setup lang="ts">
import Icon from './Icon.vue';defineProps<{label:string;value:string;caption:string;icon:string}>();
</script>
<template><article class="qn-card"><div class="qn-between"><span class="qn-muted font-semibold">{{label}}</span><span class="qn-icon-box"><Icon :name="icon"/></span></div><p class="qn-stat">{{value}}</p><p class="qn-muted">{{caption}}</p></article></template>