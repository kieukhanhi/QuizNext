<script setup lang="ts">
import {computed,ref,watch} from 'vue';
import {useForm} from '@inertiajs/vue3';
import Modal from './Modal.vue';
import QButton from './QButton.vue';
import FieldErrors from './FieldErrors.vue';
const props=withDefaults(defineProps<{kinds:string[];center?:boolean}>(),{center:false});
import {csvSpecs as specs} from './csvSpecs';
const open=ref(false);
const kind=ref(props.kinds[0]??'');
const spec=computed(()=>specs[kind.value]);
const needsPreview=computed(()=>props.center||kind.value==='questions'||kind.value==='performance');
const form=useForm({file:null as File|null,confirmed:false,update_existing:false,current_password:'',center:props.center,digest:'',performance_digest:'',cycle_id:null as number|null});
const fileKey=ref(0);
const previewRows=ref<Record<string,string|null>[]>([]);
const previewTotal=ref(0);
const previewError=ref('');
const busy=ref(false);
let previewSequence=0;
function invalidate(){previewSequence++;busy.value=false;form.digest='';form.performance_digest='';form.confirmed=false;previewRows.value=[];previewTotal.value=0;previewError.value='';}
watch(()=>[form.file,form.cycle_id,kind.value],invalidate);
async function preview(){
    if(!form.file)return;
    invalidate();const seq=previewSequence;busy.value=true;
    const body=new FormData();body.append('file',form.file);if(form.cycle_id!==null)body.append('cycle_id',String(form.cycle_id));
    try{
        const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));
        const response=await fetch('/admin/csv/'+kind.value+'/preview',{method:'POST',credentials:'same-origin',headers:{'Accept':'application/json','X-XSRF-TOKEN':token?decodeURIComponent(token.slice('XSRF-TOKEN='.length)):'','X-Requested-With':'XMLHttpRequest'},body});
        const result=await response.json();
        if(seq!==previewSequence)return;
        if(!response.ok)throw new Error(result.errors?Object.values(result.errors).flat().join(' '):result.message??'Không kiểm tra được file.');
        previewRows.value=result.rows;previewTotal.value=result.total;form.digest=result.digest;form.performance_digest=result.performance_digest??'';
    }catch(e){if(seq===previewSequence)previewError.value=e instanceof Error?e.message:'Không kiểm tra được file.';}
    finally{if(seq===previewSequence)busy.value=false;}
}
function reset(){form.reset();form.clearErrors();invalidate();fileKey.value++;}
function start(){kind.value=props.kinds[0]??'';reset();open.value=true;}
function selectFile(e:Event){form.file=(e.target as HTMLInputElement).files?.[0]??null;form.confirmed=false;form.clearErrors();}
function save(){if(!spec.value||!form.file||!form.confirmed||(needsPreview.value&&!form.digest))return;form.post('/admin/csv/'+kind.value,{forceFormData:true,preserveScroll:true,onSuccess:()=>{open.value=false;reset();},onFinish:()=>form.reset('current_password')});}
const templateHref=computed(()=>spec.value?'data:text/csv;charset=utf-8,'+encodeURIComponent('\uFEFF'+spec.value.header+'\r\n'):'');
</script>
<template>
<QButton variant="secondary" @click="start">Nhập CSV</QButton>
<Modal v-model:open="open" title="Nhập dữ liệu CSV">
<form v-if="spec" class="qn-stack" @submit.prevent="save">
<div class="qn-field"><label>Loại dữ liệu</label><select v-model="kind" class="qn-input" @change="reset"><option v-for="key in kinds" :key="key" :value="key">{{specs[key]?.label}}</option></select></div>
<p class="qn-muted">CSV UTF-8, dấu phẩy, tối đa 1.000 dòng và 2 MB. Nếu có dòng lỗi, toàn bộ lô nhập bị hủy.</p>
<a :href="templateHref" :download="'quiznext-'+kind+'-template.csv'" class="qn-button secondary">Tải file mẫu CSV</a>
<p class="break-all text-sm"><code>{{spec.header}}</code></p>
<p v-if="spec.help" class="qn-muted">{{spec.help}}</p>
<div class="qn-field"><label>File CSV</label><input :key="fileKey" type="file" accept=".csv,text/csv" class="qn-input" required @change="selectFile"/></div>
<div v-if="kind==='performance'" class="qn-field"><label>ID kỳ đánh giá</label><input v-model.number="form.cycle_id" type="number" min="1" class="qn-input" required/></div>
<QButton v-if="needsPreview" variant="secondary" :disabled="busy||!form.file||(kind==='performance'&&!form.cycle_id)" @click="preview">{{busy?'Đang kiểm tra…':'Kiểm tra và xem trước'}}</QButton>
<p v-if="previewError" role="alert" class="qn-banner">{{previewError}}</p>
<div v-if="previewRows.length" class="qn-table-scroll"><p class="qn-muted">{{previewTotal}} dòng đúng cấu trúc; hiển thị tối đa 5 dòng. {{kind==='performance'?'Đã kiểm tra điều kiện điểm.':'Kiểm tra nghiệp vụ khi xác nhận nhập.'}} Chưa lưu dữ liệu.</p><table class="qn-table"><thead><tr><th v-for="column in spec.header.split(',')" :key="column">{{column}}</th></tr></thead><tbody><tr v-for="(row,index) in previewRows" :key="index"><td v-for="column in spec.header.split(',')" :key="column">{{row[column]}}</td></tr></tbody></table></div>
<label v-if="spec.update" class="qn-row"><input v-model="form.update_existing" type="checkbox"/> Cập nhật bản ghi trùng mã (mặc định chỉ thêm mới)</label>
<div v-if="kind==='accounts'" class="qn-field"><label>Mật khẩu quản trị hiện tại (không lưu trong CSV)</label><input v-model="form.current_password" type="password" autocomplete="current-password" class="qn-input" required/></div>
<label class="qn-row"><input v-model="form.confirmed" type="checkbox" :disabled="needsPreview&&!form.digest" required/> Tôi đã kiểm tra dữ liệu và đồng ý thực hiện thao tác trên.</label>
<FieldErrors :errors="form.errors"/>
<QButton type="submit" :disabled="form.processing||!form.file||!form.confirmed||(needsPreview&&!form.digest)">{{form.processing?'Đang nhập…':'Xác nhận nhập CSV'}}</QButton>
</form>
</Modal>
</template>
