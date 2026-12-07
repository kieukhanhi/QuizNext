<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
defineProps<{page:{current_page:number;last_page:number;total:number;prev_page_url:string|null;next_page_url:string|null}}>();
</script>
<template><div class="qn-between border-t border-slate-200 pt-4 mt-3"><span class="qn-muted">{{page.total}} bản ghi · Trang {{page.current_page}} / {{page.last_page}}</span><div class="qn-row"><Link v-if="page.prev_page_url" :href="page.prev_page_url" class="qn-button secondary" preserve-scroll>Trước</Link><Link v-if="page.next_page_url" :href="page.next_page_url" class="qn-button secondary" preserve-scroll>Sau</Link></div></div></template>