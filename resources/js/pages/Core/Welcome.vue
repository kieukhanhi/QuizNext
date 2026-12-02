<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ref } from 'vue';
import Button from '../../components/ui/button/Button.vue';

defineProps<{ phase: string; status: string; appName: string }>();
const message = ref('');
async function checkCore() {
    message.value = 'Đang kiểm tra…';
    try {
        const response = await fetch('/internal/v1/core/status', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!response.ok) throw new Error('Request failed');
        const body = await response.json() as { data: { status: string } };
        message.value = body.data.status === 'foundation' ? 'Kết nối nền tảng thành công' : 'Trạng thái không xác định';
    } catch {
        message.value = 'Không kết nối được nền tảng';
    }
}
</script>

<template>
    <Head title="Core Framework" />
    <main class="mx-auto flex min-h-screen max-w-2xl flex-col justify-center gap-5 p-8">
        <p class="text-sm font-semibold uppercase tracking-widest text-muted-foreground">QuizNext · {{ phase }}</p>
        <h1 class="text-3xl font-semibold tracking-tight">Laravel Core Framework</h1>
        <p class="text-muted-foreground">Trang kiểm tra kỹ thuật Vue, Inertia và Tailwind. Chưa có dữ liệu nhân viên hoặc chức năng nghiệp vụ.</p>
        <div class="rounded-lg border bg-card p-5">
            <p>Trạng thái: {{ status }}</p>
            <Button class="mt-4" @click="checkCore">Kiểm tra kết nối</Button>
            <p class="mt-3 text-sm" role="status">{{ message }}</p>
        </div>
    </main>
</template>
