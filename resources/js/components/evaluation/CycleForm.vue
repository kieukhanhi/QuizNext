<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import QButton from '../shared/QButton.vue';
import FieldErrors from '../shared/FieldErrors.vue';
import { components, dateInput, type ComponentKey, type Config, type Cycle, type Window } from '../../modules/evaluation/types';
const props=defineProps<{cycle?:Cycle;config?:Config;revision?:number;copy?:boolean}>();
const emit=defineEmits<{saved:[]}>();
const keys=Object.keys(components) as ComponentKey[];
const selected=ref<ComponentKey[]>(props.config?keys.filter(k=>!!props.config?.components[k]):['knowledge','attitude','performance']);
const windows=ref<Record<ComponentKey,Window>>(Object.fromEntries(keys.map(k=>[k,{starts_at:dateInput(props.config?.components[k]?.starts_at??''),ends_at:dateInput(props.config?.components[k]?.ends_at??'')}])) as Record<ComponentKey,Window>);
const form=useForm({code:props.copy?'':props.cycle?.code??'',name:props.copy?'':props.cycle?.name??'',starts_at:props.copy?'':dateInput(props.cycle?.starts_at??''),ends_at:props.copy?'':dateInput(props.cycle?.ends_at??''),components:{} as Partial<Record<ComponentKey,Window>>,revision:props.revision??1});
function submit(){
    form.components=Object.fromEntries(selected.value.map(k=>[k,{...windows.value[k]}]));
    const opts={preserveScroll:true,onSuccess:()=>emit('saved')};
    if(props.copy&&props.cycle)form.post('/evaluations/'+props.cycle.id+'/copy',opts);
    else if(props.cycle)form.patch('/evaluations/'+props.cycle.id,opts);
    else form.post('/evaluations',opts);
}
function fillWindows(){for(const k of selected.value)windows.value[k]={starts_at:form.starts_at,ends_at:form.ends_at};}
</script>
<template><form class="grid gap-4" @submit.prevent="submit"><FieldErrors :errors="form.errors"/><p class="qn-muted">Mọi thời điểm nhập theo UTC (giờ Việt Nam trừ 7 giờ). Thời hạn kết thúc không bao gồm thời điểm cuối.</p><div class="qn-field"><label for="cycle-code">Mã kỳ</label><input id="cycle-code" v-model="form.code" class="qn-input" required maxlength="100" placeholder="2027-H1"/></div><div class="qn-field"><label for="cycle-name">Tên kỳ</label><input id="cycle-name" v-model="form.name" class="qn-input" required maxlength="255"/></div><div class="grid gap-3 sm:grid-cols-2"><div class="qn-field"><label for="cycle-start">Bắt đầu (UTC)</label><input id="cycle-start" v-model="form.starts_at" class="qn-input" type="datetime-local" required/></div><div class="qn-field"><label for="cycle-end">Kết thúc (UTC)</label><input id="cycle-end" v-model="form.ends_at" class="qn-input" type="datetime-local" required/></div></div><template v-if="!copy"><div class="qn-between"><h3 class="font-semibold">Hạng mục đánh giá</h3><QButton variant="secondary" @click="fillWindows">Dùng thời hạn kỳ</QButton></div><div v-for="k in keys" :key="k" class="rounded-lg border border-slate-200 p-3"><label class="qn-row font-semibold"><input v-model="selected" type="checkbox" :value="k"/>{{components[k]}}</label><div v-if="selected.includes(k)" class="grid gap-3 mt-3 sm:grid-cols-2"><div class="qn-field"><label :for="k+'-start'">Bắt đầu (UTC)</label><input :id="k+'-start'" v-model="windows[k].starts_at" class="qn-input" type="datetime-local" required/></div><div class="qn-field"><label :for="k+'-end'">Kết thúc (UTC)</label><input :id="k+'-end'" v-model="windows[k].ends_at" class="qn-input" type="datetime-local" required/></div></div></div></template><p v-else class="qn-muted">Sao chép danh mục hạng mục, đặt thời hạn theo kỳ mới; không sao chép nhân viên, miễn đánh giá, kết quả hoặc lịch sử.</p><QButton type="submit" :disabled="form.processing">Lưu kỳ nháp</QButton></form></template>