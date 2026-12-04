<script setup lang="ts">
import {Head,router,useForm} from '@inertiajs/vue3';
import {ref} from 'vue';
import WorkspaceLayout from '../../layouts/WorkspaceLayout.vue';
import PageHeading from '../../components/shared/PageHeading.vue';
import CsvBatchDialog from '../../components/shared/CsvBatchDialog.vue';
import QButton from '../../components/shared/QButton.vue';
import Modal from '../../components/shared/Modal.vue';
import FieldErrors from '../../components/shared/FieldErrors.vue';
import ServerPagination from '../../components/shared/ServerPagination.vue';
import type {Pagination} from '../../types/pagination';
type Employee={id:number;code:string;full_name:string};
type ManagerLink={id:number;employee_code:string;employee_name:string;manager_code:string;manager_name:string;relation_type:string;valid_from:string};
const props=defineProps<{employees:Employee[];links:Pagination<ManagerLink>;filters:{search?:string;relation_type?:string}}>();
const labels:Record<string,string>={team_leader:'Trưởng nhóm',sales_supervisor:'Giám sát kinh doanh',regional_manager:'Quản lý vùng'};
const search=ref(props.filters.search??'');
const relation=ref(props.filters.relation_type??'');
const open=ref(false);
const form=useForm({employee_id:null as number|null,manager_id:null as number|null,relation_type:'team_leader'});
function filter(){router.get('/admin/manager-links',{search:search.value,relation_type:relation.value},{preserveState:true,preserveScroll:true});}
function start(){form.reset();form.clearErrors();open.value=true;}
function save(){form.post('/admin/manager-links',{preserveScroll:true,onSuccess:()=>{open.value=false;form.reset();}});}
</script>
<template>
<Head title="Tuyến quản lý"/>
<WorkspaceLayout title="Tuyến quản lý">
<PageHeading title="Tuyến quản lý" subtitle="Quản lý quan hệ giữa nhân viên và người quản lý. Các thay đổi có hiệu lực từ thời điểm gán." eyebrow="Organization">
<CsvBatchDialog :kinds="['managers']"/>
<QButton @click="start">Gán quản lý</QButton>
</PageHeading>
<section class="qn-card">
<form class="qn-row mb-4" @submit.prevent="filter">
<div class="qn-field flex-1"><label for="manager-search">Tìm kiếm</label><input id="manager-search" v-model="search" class="qn-input" placeholder="Tên hoặc mã nhân viên / quản lý" maxlength="100"/></div>
<div class="qn-field"><label for="manager-type">Loại quản lý</label><select id="manager-type" v-model="relation" class="qn-input"><option value="">Tất cả</option><option v-for="(label,key) in labels" :key="key" :value="key">{{label}}</option></select></div>
<QButton class="self-end" type="submit">Lọc</QButton>
</form>
<div class="qn-table-scroll"><table class="qn-table">
<thead><tr><th>Tên nhân viên</th><th>Tên quản lý</th><th>Loại</th><th>Hiệu lực từ (UTC)</th></tr></thead>
<tbody><tr v-for="link in links.data" :key="link.id">
<td><div class="font-semibold">{{link.employee_name}}</div><span class="qn-muted text-xs">{{link.employee_code}}</span></td>
<td><div class="font-semibold">{{link.manager_name}}</div><span class="qn-muted text-xs">{{link.manager_code}}</span></td>
<td>{{labels[link.relation_type]??'Chưa xác định'}}</td>
<td>{{link.valid_from.slice(0,19)}}</td>
</tr></tbody></table></div>
<p v-if="!links.data.length" class="qn-muted py-4">Không tìm thấy tuyến quản lý.</p>
<ServerPagination :page="links"/>
</section>
<Modal v-model:open="open" title="Gán tuyến quản lý">
<form class="grid gap-4" @submit.prevent="save">
<FieldErrors :errors="form.errors"/>
<div class="qn-field"><label for="managed">Nhân viên</label><select id="managed" v-model="form.employee_id" class="qn-input" required><option :value="null">Chọn</option><option v-for="e in employees" :key="e.id" :value="e.id">{{e.code}} · {{e.full_name}}</option></select></div>
<div class="qn-field"><label for="manager">Quản lý</label><select id="manager" v-model="form.manager_id" class="qn-input" required><option :value="null">Chọn</option><option v-for="e in employees" :key="e.id" :value="e.id">{{e.code}} · {{e.full_name}}</option></select></div>
<div class="qn-field"><label for="relation">Loại quan hệ</label><select id="relation" v-model="form.relation_type" class="qn-input"><option v-for="(label,key) in labels" :key="key" :value="key">{{label}}</option></select></div>
<p class="qn-muted">Danh sách chọn tối đa 1.000 nhân viên. Quan hệ cùng loại trước đó sẽ kết thúc hiệu lực khi gán mới.</p>
<QButton type="submit" :disabled="form.processing">Gán quản lý</QButton>
</form></Modal>
</WorkspaceLayout>
</template>
