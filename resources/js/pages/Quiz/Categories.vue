<script setup lang="ts">
import {Head,useForm} from '@inertiajs/vue3';
import {ref} from 'vue';
import WorkspaceLayout from '../../layouts/WorkspaceLayout.vue';
import PageHeading from '../../components/shared/PageHeading.vue';
import QButton from '../../components/shared/QButton.vue';
import Modal from '../../components/shared/Modal.vue';
import FieldErrors from '../../components/shared/FieldErrors.vue';
type Category={id:number;code:string;name:string;state:string};
defineProps<{categories:Category[]}>();
const open=ref(false),editId=ref<number|null>(null);
const form=useForm({code:'',name:'',state:'active'});
function edit(item?:Category){editId.value=item?.id??null;form.reset();form.clearErrors();if(item){form.code=item.code;form.name=item.name;form.state=item.state;}open.value=true;}
function save(){const opts={preserveScroll:true,onSuccess:()=>{open.value=false;}};if(editId.value===null)form.post('/question-bank/categories',opts);else form.patch('/question-bank/categories/'+editId.value,opts);}
</script>
<template>
<Head title="Chủ đề câu hỏi"/><WorkspaceLayout title="Chủ đề câu hỏi">
<PageHeading title="Chủ đề câu hỏi" subtitle="Quản lý mã, tên, trạng thái chủ đề độc lập với ngân hàng câu hỏi." eyebrow="Question Bank"><QButton @click="edit()">Thêm chủ đề</QButton></PageHeading>
<section class="qn-card">
<div class="qn-table-scroll"><table class="qn-table"><thead><tr><th>Mã chủ đề</th><th>Tên chủ đề</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
<tbody><tr v-for="c in categories" :key="c.id"><td>{{c.code}}</td><td>{{c.name}}</td><td>{{c.state==='active'?'Hoạt động':'Ngừng sử dụng'}}</td><td><QButton variant="secondary" @click="edit(c)">Sửa</QButton></td></tr></tbody>
</table></div><p v-if="!categories.length" class="qn-muted py-4">Chưa có chủ đề.</p></section>
<Modal v-model:open="open" :title="editId===null?'Thêm chủ đề':'Sửa chủ đề'"><form class="grid gap-4" @submit.prevent="save">
<FieldErrors :errors="form.errors"/><div class="qn-field"><label for="cat-code">Mã chủ đề</label><input id="cat-code" v-model="form.code" class="qn-input" maxlength="100" required/></div>
<div class="qn-field"><label for="cat-name">Tên chủ đề</label><input id="cat-name" v-model="form.name" class="qn-input" maxlength="255" required/></div>
<div class="qn-field"><label for="cat-state">Trạng thái</label><select id="cat-state" v-model="form.state" class="qn-input"><option value="active">Hoạt động</option><option value="inactive">Ngừng sử dụng</option></select></div>
<QButton type="submit" :disabled="form.processing">{{form.processing?'Đang lưu...':'Lưu chủ đề'}}</QButton>
</form></Modal></WorkspaceLayout></template>
