<script setup lang="ts">
import {Head,Link,router,useForm} from '@inertiajs/vue3';
import {ref} from 'vue';
import WorkspaceLayout from '../../layouts/WorkspaceLayout.vue';
import PageHeading from '../../components/shared/PageHeading.vue';
import CsvBatchDialog from '../../components/shared/CsvBatchDialog.vue';
import QButton from '../../components/shared/QButton.vue';
import Modal from '../../components/shared/Modal.vue';
import FieldErrors from '../../components/shared/FieldErrors.vue';
import ServerPagination from '../../components/shared/ServerPagination.vue';
import type {Pagination} from '../../types/pagination';
type Category={id:number;code:string;name:string;state:string;question_count:number};
const props=defineProps<{categories:Pagination<Category>;search:string}>();
const search=ref(props.search);
const catOpen=ref(false);
const catId=ref<number|null>(null);
const cat=useForm({code:'',name:'',state:'active'});
function editCategory(category?:Category){catId.value=category?.id??null;cat.reset();cat.clearErrors();if(category){cat.code=category.code;cat.name=category.name;cat.state=category.state;}catOpen.value=true;}
function saveCategory(){if(cat.processing)return;const opts={preserveScroll:true,onSuccess:()=>{catOpen.value=false;cat.reset();}};if(catId.value===null)cat.post('/question-bank/categories',opts);else cat.patch('/question-bank/categories/'+catId.value,opts);}
</script>
<template>
<Head title="Chủ đề câu hỏi"/><WorkspaceLayout title="Chủ đề câu hỏi">
<PageHeading title="Chủ đề câu hỏi" subtitle="Quản lý danh mục dùng chung cho ngân hàng câu hỏi và cấu hình đề thi." eyebrow="Question Bank">
<CsvBatchDialog :kinds="['categories']"/><QButton @click="editCategory()">Thêm chủ đề</QButton>
</PageHeading>
<section class="qn-card">
<form class="qn-row mb-4" @submit.prevent="router.get('/question-bank/categories',{search},{preserveState:true})"><label for="category-search">Tìm kiếm</label><input id="category-search" v-model="search" class="qn-input !w-auto" placeholder="Mã hoặc tên chủ đề" maxlength="100"/><QButton type="submit">Tìm</QButton></form>
<div class="qn-table-scroll"><table class="qn-table"><thead><tr><th>ID</th><th>Mã chủ đề</th><th>Tên chủ đề</th><th>Số câu hỏi</th><th>Trạng thái</th><th>Thao tác</th></tr></thead><tbody><tr v-for="c in categories.data" :key="c.id"><td>{{c.id}}</td><td>{{c.code}}</td><td class="font-semibold">{{c.name}}</td><td><Link :href="'/question-bank?category_id='+c.id" class="font-semibold text-blue-700">{{c.question_count}}</Link></td><td><span class="qn-badge">{{c.state==='active'?'Hoạt động':'Ngừng sử dụng'}}</span></td><td><QButton variant="secondary" @click="editCategory(c)">Sửa</QButton></td></tr></tbody></table></div>
<p v-if="!categories.data.length" class="qn-muted py-4">Chưa có chủ đề phù hợp.</p><ServerPagination :page="categories"/>
</section>
<Modal v-model:open="catOpen" :title="catId===null?'Thêm chủ đề':'Chỉnh sửa chủ đề'"><form class="grid gap-3" @submit.prevent="saveCategory"><FieldErrors :errors="cat.errors"/><div class="qn-field"><label for="category-code">Mã chủ đề</label><input id="category-code" v-model="cat.code" class="qn-input" maxlength="100" required/></div><div class="qn-field"><label for="category-name">Tên chủ đề</label><input id="category-name" v-model="cat.name" class="qn-input" maxlength="255" required/></div><div v-if="catId!==null" class="qn-field"><label for="category-state">Trạng thái</label><select id="category-state" v-model="cat.state" class="qn-input"><option value="active">Hoạt động</option><option value="inactive">Ngừng sử dụng</option></select></div><p v-if="catId!==null" class="qn-muted">Ngừng sử dụng sẽ loại chủ đề khỏi nguồn chọn câu hỏi cho đề mới. Các liên kết và đề đã công bố vẫn được giữ. Đổi tên có thể thay đổi nhãn hiển thị ở những nơi đọc danh mục hiện tại.</p><QButton type="submit" :disabled="cat.processing">Lưu chủ đề</QButton></form></Modal>
</WorkspaceLayout></template>
