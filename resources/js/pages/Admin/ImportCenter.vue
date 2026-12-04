<script setup lang="ts">
import {Head,Link} from '@inertiajs/vue3';
import {computed} from 'vue';
import WorkspaceLayout from '../../layouts/WorkspaceLayout.vue';
import PageHeading from '../../components/shared/PageHeading.vue';
import CsvBatchDialog from '../../components/shared/CsvBatchDialog.vue';
import ServerPagination from '../../components/shared/ServerPagination.vue';
import {csvSpecs} from '../../components/shared/csvSpecs';
import type {Pagination} from '../../types/pagination';
type Batch={id:number;occurred_at:string;resource_type:string;resource_id:string|null};
const props=defineProps<{kinds:string[];counts:Record<string,number>;history:Pagination<Batch>;questionCategories:{id:number;code:string;name:string}[]}>();
const order=['units','positions','groups','employees','managers','accounts','cycles','participants','categories','questions','exams','criteria','assignments','performance','passport-tasks','passport-periods','help','scoring','workflows','notification'];
const dependencies:Record<string,string>={units:'Đơn vị cha (nếu có) trước đơn vị con',positions:'Không',groups:'Không',employees:'Phòng ban, chức danh, nhóm (nếu có)',managers:'Nhân viên và người quản lý phải tồn tại',accounts:'Nhân viên; email đã xác minh',cycles:'Lịch và thành phần đã duyệt',participants:'Kỳ nháp, nhân viên',categories:'Không',questions:'Chủ đề; mapping đáp án và độ khó đã duyệt',exams:'Kỳ, nhóm, chủ đề',criteria:'Bộ tiêu chí đã duyệt',assignments:'Người tham gia, bộ tiêu chí, người đánh giá',performance:'Kỳ và người tham gia đủ điều kiện', 'passport-tasks':'Nhóm và nhiệm vụ đã duyệt','passport-periods':'Phiên bản nhiệm vụ đã công bố',help:'Nhóm nhân viên',scoring:'Chính sách điểm; chỉ lưu nháp',workflows:'Chính sách duyệt; chỉ lưu nháp',notification:'Mã sự kiện và phiên bản'};
const visible=computed(()=>order.filter(k=>props.kinds.includes(k)));
const imported=computed(()=>visible.value.filter(k=>Number(props.counts[k]??0)>0).length);
const moduleLinks:Record<string,string>={units:'/admin/catalogs',positions:'/admin/catalogs',groups:'/admin/catalogs',employees:'/admin/employees',managers:'/admin/manager-links',accounts:'/admin/accounts',cycles:'/evaluations',participants:'/evaluations',categories:'/question-bank/categories',questions:'/question-bank',exams:'/quiz/exams',criteria:'/assessment/templates',assignments:'/assessment',performance:'/performance','passport-tasks':'/passport/catalog','passport-periods':'/passport/catalog',help:'/support',scoring:'/scoring/rules',workflows:'/scoring/workflows',notification:'/notifications/manage'};
</script>
<template>
<Head title="Trung tâm nhập dữ liệu"/><WorkspaceLayout title="Trung tâm nhập dữ liệu">
<PageHeading title="Trung tâm nhập dữ liệu" subtitle="Nhập CSV theo thứ tự phụ thuộc. Giữ nguyên chức năng tại từng module." eyebrow="Data Import"/>
<div class="qn-grid-4 mb-4">
<section class="qn-card"><p class="qn-muted">Loại dữ liệu được phép</p><h2 class="qn-h2">{{visible.length}}</h2></section>
<section class="qn-card"><p class="qn-muted">Đã có lô nhập của bạn</p><h2 class="qn-h2">{{imported}}</h2></section>
<section class="qn-card"><p class="qn-muted">Chưa ghi nhận lô CSV của bạn</p><h2 class="qn-h2">{{visible.length-imported}}</h2></section>
<section class="qn-card"><p class="qn-muted">Lô nhập thành công của bạn</p><h2 class="qn-h2">{{history.total}}</h2></section>
</div>
<section class="qn-card mb-4"><h2 class="qn-h2 mb-3">Danh sách nhập dữ liệu</h2><p class="qn-muted mb-3">Thứ tự menu khác thứ tự phụ thuộc khi nhập: cần nhập nhân viên trước tuyến quản lý. Mã tham chiếu phải tồn tại; không tự tạo dữ liệu hoặc suy ra chính sách. Trạng thái là lịch sử lô CSV của tài khoản hiện tại, không phải độ đầy đủ dữ liệu.</p>
<div class="qn-table-scroll"><table class="qn-table"><thead><tr><th>STT</th><th>Loại dữ liệu</th><th>Điều kiện trước khi nhập</th><th>Lô đã nhập</th><th>Thao tác</th></tr></thead><tbody>
<tr v-for="(kind,index) in visible" :key="kind"><td>{{index+1}}</td><td><Link :href="moduleLinks[kind]!" class="font-semibold text-blue-700">{{csvSpecs[kind]?.label}}</Link></td><td>{{dependencies[kind]}}</td><td>{{counts[kind]??0}}</td><td><CsvBatchDialog :kinds="[kind]" :categories="questionCategories" center/></td></tr>
</tbody></table></div></section>
<section class="qn-card"><h2 class="qn-h2 mb-3">Lịch sử nhập CSV của bạn</h2><p v-if="!history.data.length" class="qn-muted">Chưa có lô nhập được ghi nhận.</p><div v-else class="qn-table-scroll"><table class="qn-table"><thead><tr><th>Thời gian UTC</th><th>Loại dữ liệu</th><th>Số dòng</th><th>Kết quả</th></tr></thead><tbody><tr v-for="batch in history.data" :key="batch.id"><td>{{batch.occurred_at}}</td><td>{{csvSpecs[batch.resource_type]?.label}}</td><td>{{batch.resource_id}}</td><td>Thành công</td></tr></tbody></table></div><ServerPagination :page="history"/></section>
</WorkspaceLayout></template>
