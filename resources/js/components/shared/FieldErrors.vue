<script setup lang="ts">
defineProps<{errors:Record<string,string|undefined>}>();
</script>
<template><div v-if="Object.values(errors).some(Boolean)" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-800"><p class="font-semibold">Vui lòng kiểm tra dữ liệu.</p><ul class="list-disc pl-5"><li v-for="(message,key) in errors" :key="key">{{message}}</li></ul></div></template>