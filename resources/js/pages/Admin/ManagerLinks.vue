<script setup lang="ts">
import {Head,useForm} from '@inertiajs/vue3';
import WorkspaceLayout from '../../layouts/WorkspaceLayout.vue';
import PageHeading from '../../components/shared/PageHeading.vue';
import QButton from '../../components/shared/QButton.vue';
import FieldErrors from '../../components/shared/FieldErrors.vue';
import ServerPagination from '../../components/shared/ServerPagination.vue';
import type {Pagination} from '../../types/pagination';
type Employee={id:number;code:string;full_name:string};
type ManagerLink={id:number;employee_name:string;manager_name:string;relation_type:string;valid_from:string};
defineProps<{employees:Employee[];links:Pagination<ManagerLink>}>();
const manager=useForm({employee_id:null as number|null,manager_id:null as number|null,relation_type:'team_leader'});
const labels:Record<string,string>={team_leader:'Trưởng nhóm',sales_supervisor:'Giám sát kinh doanh',regional_manager:'Quản lý vùng'};
</script>
<template>
<Head title="Tuyến quản lý"/><WorkspaceLayout title="Tuyến quản lý">
<PageHeading title="Tuyến quản lý" subtitle="Quan hệ nhân viên và cấp quản lý." eyebrow="Organization"/>
<section class="qn-card mb-5"><h2 class="qn-h2 mb-4">Gán tuyến quản lý</h2>
<form class="grid gap-4 sm:grid-cols-3" @submit.prevent="manager.post('/admin/manager-links',{preserveScroll:true,onSuccess:()=>manager.reset()})">
<div class="sm:col-span-3"><FieldErrors :errors="manager.errors"/></div>
<div class="qn-field"><label for="managed">Nhân viên</label><select id="managed" v-model="manager.employee_id" class="qn-input" required><option :value="null">Chọn</option><option v-for="e in employees" :key="e.id" :value="e.id">{{e.code}} · {{e.full_name}}</option></select></div>
<div class="qn-field"><label for="manager">Quản lý</label><select id="manager" v-model="manager.manager_id" class="qn-input" required><option :value="null">Chọn</option><option v-for="e in employees" :key="e.id" :value="e.id">{{e.code}} · {{e.full_name}}</option></select></div>
<div class="qn-field"><label for="relation">Loại quan hệ</label><select id="relation" v-model="manager.relation_type" class="qn-input"><option value="team_leader">Trưởng nhóm</option><option value="sales_supervisor">Giám sát kinh doanh</option><option value="regional_manager">Quản lý vùng</option></select></div>
<QButton type="submit" :disabled="manager.processing">Gán quản lý</QButton></form>
<p class="qn-muted mt-2">Danh sách lựa chọn tối đa 1000 nhân viên; tìm kiếm nâng cao sẽ bổ sung theo nhu cầu.</p>
</section>
<section class="qn-card"><h2 class="qn-h2 mb-4">Danh sách tuyến quản lý</h2>
<div class="qn-table-scroll"><table class="qn-table"><thead><tr><th>Tên nhân viên</th><th>Tên quản lý</th><th>Loại</th><th>Hiệu lực từ</th></tr></thead>
<tbody><tr v-for="l in links.data" :key="l.id"><td>{{l.employee_name}}</td><td>{{l.manager_name}}</td><td>{{labels[l.relation_type]??l.relation_type}}</td><td>{{l.valid_from}}</td></tr></tbody>
</table></div>
<p v-if="!links.data.length" class="qn-muted py-4">Chưa có tuyến quản lý.</p><ServerPagination :page="links"/></section>
</WorkspaceLayout></template>
