<script setup lang="ts">
import {Head,Link,router,useForm} from '@inertiajs/vue3';
import {computed,ref} from 'vue';
import WorkspaceLayout from '../../layouts/WorkspaceLayout.vue';
import PageHeading from '../../components/shared/PageHeading.vue';
import QButton from '../../components/shared/QButton.vue';
import Modal from '../../components/shared/Modal.vue';
import FieldErrors from '../../components/shared/FieldErrors.vue';
import ServerPagination from '../../components/shared/ServerPagination.vue';
import QuestionForm from '../../components/quiz/QuestionForm.vue';
import type {Pagination} from '../../types/pagination';
type Question={id:number;code:string;state:string;revision:number;prompt:string;difficulty:string};
const props=defineProps<{questions:Pagination<Question>;categories:{id:number;code:string;name:string;state:string}[];groups:{id:number;name:string}[];images:{id:number;original_name:string}[];search:string}>();
const search=ref(props.search),open=ref(false),importOpen=ref(false),imageOpen=ref(false);
const cats=computed(()=>props.categories.filter(c=>c.state==='active'));
const csv=useForm({csv:'',category_id:null as number|null});
const upload=useForm({image:null as File|null});
function pickImage(e:Event){upload.image=(e.target as HTMLInputElement).files?.[0]??null;}
</script>
<template>
<Head title="Ngân hàng câu hỏi"/><WorkspaceLayout title="Ngân hàng câu hỏi">
<PageHeading title="Ngân hàng câu hỏi" subtitle="Câu hỏi một đáp án đúng, có quản lý phiên bản." eyebrow="Question Bank">
<Link href="/question-bank/categories" class="qn-button secondary">Quản lý chủ đề</Link>
<QButton variant="secondary" @click="importOpen=true">Nhập CSV</QButton>
<QButton variant="secondary" @click="imageOpen=true">Tải ảnh minh họa</QButton>
<QButton @click="open=true">Thêm câu hỏi</QButton></PageHeading>
<section class="qn-card">
<form class="qn-row mb-4" @submit.prevent="router.get('/question-bank',{search},{preserveState:true})"><label for="bank-search">Tìm mã</label><input id="bank-search" v-model="search" class="qn-input !w-auto"/><QButton type="submit">Tìm</QButton></form>
<div class="qn-table-scroll"><table class="qn-table"><thead><tr><th>Mã</th><th>Câu hỏi</th><th>Độ khó</th><th>Phiên bản</th><th>Trạng thái</th></tr></thead>
<tbody><tr v-for="q in questions.data" :key="q.id"><td><Link :href="'/question-bank/'+q.id" class="font-semibold text-blue-700">{{q.code}}</Link></td><td>{{q.prompt}}</td><td>{{q.difficulty==='easy'?'Dễ':q.difficulty==='medium'?'Trung bình':q.difficulty==='hard'?'Khó':q.difficulty}}</td><td>v{{q.revision}}</td><td>{{q.state}}</td></tr></tbody></table></div><ServerPagination :page="questions"/></section>
<Modal v-model:open="open" title="Thêm câu hỏi" drawer><QuestionForm v-if="open" :categories="cats" :groups="groups" :images="images" @saved="open=false"/></Modal>
<Modal v-model:open="importOpen" title="Nhập câu hỏi CSV" drawer>
<form class="grid gap-3" @submit.prevent="csv.post('/question-bank/import',{onSuccess:()=>{importOpen=false;csv.reset()}})">
<p class="qn-muted">Dán CSV UTF-8 tối đa 100 câu, 4 lựa chọn, đáp án A/B/C/D. Mỗi dòng có thể mang mã chủ đề, hoặc chọn một chủ đề áp dụng cho cả file. Một dòng lỗi sẽ rollback toàn bộ.</p>
<div class="qn-field"><label for="bank-csv-category">Chủ đề cho toàn bộ file (tùy chọn)</label>
<select id="bank-csv-category" v-model="csv.category_id" class="qn-input"><option :value="null">Dùng chủ đề trong CSV</option><option v-for="c in cats" :key="c.id" :value="c.id">{{c.name}} ({{c.code}})</option></select></div>
<p class="qn-muted">CSV theo mã chủ đề:</p><code class="break-all text-xs">code,category_code,difficulty,prompt,option_a,option_b,option_c,option_d,correct</code>
<p class="qn-muted">Nếu chọn chủ đề ở trên: bỏ cột category_code. Mẫu có category_id trước đây vẫn được hỗ trợ.</p>
<FieldErrors :errors="csv.errors"/>
<div class="qn-field"><label for="bank-csv">Nội dung CSV</label><textarea id="bank-csv" v-model="csv.csv" class="qn-input min-h-48" required maxlength="200000" :disabled="csv.processing"/></div>
<div v-if="csv.processing" class="qn-muted" role="status" aria-live="polite">Đang nhập dữ liệu, không gửi lại biểu mẫu...</div>
<QButton type="submit" :disabled="csv.processing"><span v-if="csv.processing" class="mr-2 inline-block h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden="true"></span>{{csv.processing?'Đang import...':'Bắt đầu import'}}</QButton>
</form></Modal>
<Modal v-model:open="imageOpen" title="Tải ảnh minh họa"><form class="grid gap-3" @submit.prevent="upload.post('/question-bank/images',{forceFormData:true,onSuccess:()=>{imageOpen=false;upload.reset()}})"><p class="qn-muted">Chỉ ảnh PNG/JPEG thử nghiệm, tối đa 5 MB, 4 triệu pixel. Ảnh được mã hóa lại thành PNG và lưu riêng tư. Không sử dụng dữ liệu thật.</p><FieldErrors :errors="upload.errors"/><div class="qn-field"><label for="quiz-image-upload">Ảnh</label><input id="quiz-image-upload" type="file" accept="image/png,image/jpeg" class="qn-input" required @change="pickImage"/></div><QButton type="submit" :disabled="upload.processing||!upload.image">Tải ảnh</QButton></form></Modal>
</WorkspaceLayout></template>
