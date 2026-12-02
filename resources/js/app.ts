import { createInertiaApp } from '@inertiajs/vue3';
import type { DefineComponent } from 'vue';

const pages = import.meta.glob<{ default: DefineComponent }>('./pages/**/*.vue');

void createInertiaApp({
    title: (title) => title ? title + ' | QuizNext' : 'QuizNext',
    resolve: async (name) => {
        const load = pages['./pages/' + name + '.vue'];
        if (!load) throw new Error('Page not found');
        return (await load()).default;
    },
    progress: { color: '#2563eb' },
});
