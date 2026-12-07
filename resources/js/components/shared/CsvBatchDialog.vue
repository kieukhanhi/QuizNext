<script setup lang="ts">
import {computed,ref,watch} from 'vue';
import {useForm} from '@inertiajs/vue3';
import Modal from './Modal.vue';
import QButton from './QButton.vue';
import FieldErrors from './FieldErrors.vue';
const props=withDefaults(defineProps<{kinds:string[];center?:boolean;categories?:{id:number;code:string;name:string}[]}>(),{center:false});
import {csvSpecs as specs} from './csvSpecs';
const open=ref(false);
const kind=ref(props.kinds[0]??'');
const spec=computed(()=>specs[kind.value]);
const needsPreview=computed(()=>props.center||kind.value==='questions'||kind.value==='performance');
const form=useForm({file:null as File|null,confirmed:false,update_existing:false,current_password:'',center:props.center,digest:'',performance_digest:'',cycle_id:null as number|null,category_mode:'auto',category_id:null as number|null});
const fileKey=ref(0);
const sourceMode=ref('file');
const paste=ref('');
const header=computed(()=>kind.value==='questions'&&form.category_mode==='manual'?spec.value?.header.replace('category_code,',''):spec.value?.header);
const previewColumns=computed(()=>kind.value==='questions'?['code','category_code','category_name','difficulty','prompt','option_a','option_b','option_c','option_d','correct']:(header.value??'').split(','));
function changeSource(){form.file=null;paste.value='';fileKey.value++;}
function pasteFile(){form.file=paste.value?new File([paste.value],'questions.csv',{type:'text/csv'}):null;}
function changeCategoryMode(){form.category_id=null;}
const ready=computed(()=>!!form.file&&(kind.value!=='questions'||form.category_mode!=='manual'||!!form.category_id));

const previewRows=ref<Record<string,string|null>[]>([]);
const previewTotal=ref(0);
const previewError=ref('');
const busy=ref(false);
let previewSequence=0;
function invalidate(){previewSequence++;busy.value=false;form.digest='';form.performance_digest='';form.confirmed=false;previewRows.value=[];previewTotal.value=0;previewError.value='';}
watch(()=>[form.file,form.cycle_id,kind.value,form.category_mode,form.category_id],invalidate);
async function preview(){
    if(!form.file||!ready.value||form.processing||busy.value)return;
    invalidate();const seq=previewSequence;busy.value=true;
    const body=new FormData();body.append('file',form.file);if(form.cycle_id!==null)body.append('cycle_id',String(form.cycle_id));if(kind.value==='questions'){body.append('category_mode',form.category_mode);if(form.category_id!==null)body.append('category_id',String(form.category_id));}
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
function reset(){sourceMode.value='file';paste.value='';form.reset();form.clearErrors();invalidate();fileKey.value++;}
function start(){kind.value=props.kinds[0]??'';reset();open.value=true;}
function selectFile(e:Event){form.file=(e.target as HTMLInputElement).files?.[0]??null;form.confirmed=false;form.clearErrors();}
function save(){if(form.processing||busy.value||!spec.value||!ready.value||!form.confirmed||(needsPreview.value&&!form.digest))return;form.post('/admin/csv/'+kind.value,{forceFormData:true,preserveScroll:true,onSuccess:()=>{open.value=false;reset();},onFinish:()=>form.reset('current_password')});}
const templateHref=computed(()=>spec.value?'data:text/csv;charset=utf-8,'+encodeURIComponent('\uFEFF'+header.value+'\r\n'):'');
</script>
<template>
<QButton variant="secondary" @click="start">Nhập CSV</QButton>
<Modal v-model:open="open" title="Nhập dữ liệu CSV" :locked="form.processing">
<form v-if="spec" class="qn-stack" :aria-busy="form.processing" @submit.prevent="save">
<fieldset :disabled="form.processing" class="qn-stack min-w-0">
<div class="qn-field"><label>Loại dữ liệu</label><select v-model="kind" class="qn-input" @change="reset"><option v-for="key in kinds" :key="key" :value="key">{{specs[key]?.label}}</option></select></div>
<p class="qn-muted">CSV UTF-8, dấu phẩy, tối đa {{kind==='questions'||kind==='performance'?'100 dòng và 200.000 ký tự':'1.000 dòng và 2 MB'}}. Nếu có dòng lỗi, toàn bộ lô nhập bị hủy.</p>
<div v-if="kind==='questions'" class="qn-stack">
<div class="qn-field"><label>Phương thức gán chủ đề</label><select v-model="form.category_mode" class="qn-input" @change="changeCategoryMode"><option value="auto">Tự động theo mã chủ đề trong CSV (hoặc ID cũ)</option><option value="manual">Chọn một chủ đề cho cả file</option></select></div>
<div v-if="form.category_mode==='manual'" class="qn-field"><label>Chủ đề</label><select v-model="form.category_id" class="qn-input" required><option :value="null">Chọn chủ đề</option><option v-for="c in categories??[]" :key="c.id" :value="c.id">{{c.name}} ({{c.code}})</option></select><p class="qn-muted">Không cần cột chủ đề; nếu file đã có mã hoặc ID thì phải khớp lựa chọn.</p></div>
<div class="qn-field"><label>Nguồn CSV</label><select v-model="sourceMode" class="qn-input" @change="changeSource"><option value="file">Tải file CSV</option><option value="paste">Dán nội dung CSV</option></select></div>
</div>
<a :href="templateHref" :download="'quiznext-'+kind+'-template.csv'" class="qn-button secondary">Tải file mẫu CSV</a>
<p class="break-all text-sm"><code>{{header}}</code></p>
<p v-if="spec.help" class="qn-muted">{{spec.help}}</p>
<div v-if="kind==='questions'&&sourceMode==='paste'" class="qn-field"><label for="question-paste">Nội dung CSV</label><textarea id="question-paste" v-model="paste" class="qn-input min-h-40" maxlength="200000" required @input="pasteFile"/></div>
<div v-else class="qn-field"><label>File CSV</label><input :key="fileKey" type="file" accept=".csv,text/csv" class="qn-input" required @change="selectFile"/></div>
<div v-if="kind==='performance'" class="qn-field"><label>ID kỳ đánh giá</label><input v-model.number="form.cycle_id" type="number" min="1" class="qn-input" required/></div>
<QButton v-if="needsPreview" variant="secondary" :disabled="busy||!ready||(kind==='performance'&&!form.cycle_id)" @click="preview">{{busy?'Đang kiểm tra…':'Kiểm tra và xem trước'}}</QButton>
<p v-if="previewError" role="alert" class="qn-banner">{{previewError}}</p>
<div v-if="previewRows.length" class="qn-table-scroll"><p class="qn-muted">{{previewTotal}} dòng đúng cấu trúc; hiển thị tối đa 5 dòng. {{kind==='questions'?'Đã kiểm tra chủ đề và dữ liệu câu hỏi.':kind==='performance'?'Đã kiểm tra điều kiện điểm.':'Kiểm tra nghiệp vụ khi xác nhận nhập.'}} Chưa lưu dữ liệu.</p><table class="qn-table"><thead><tr><th v-for="column in previewColumns" :key="column">{{column}}</th></tr></thead><tbody><tr v-for="(row,index) in previewRows" :key="index"><td v-for="column in previewColumns" :key="column">{{row[column]}}</td></tr></tbody></table></div>
<label v-if="spec.update" class="qn-row"><input v-model="form.update_existing" type="checkbox"/> Cập nhật bản ghi trùng mã (mặc định chỉ thêm mới)</label>
<div v-if="kind==='accounts'" class="qn-field"><label>Mật khẩu quản trị hiện tại (không lưu trong CSV)</label><input v-model="form.current_password" type="password" autocomplete="current-password" class="qn-input" required/></div>
<label class="qn-row"><input v-model="form.confirmed" type="checkbox" :disabled="needsPreview&&!form.digest" required/> Tôi đã kiểm tra dữ liệu và đồng ý thực hiện thao tác trên.</label>
<FieldErrors :errors="form.errors"/>
<QButton type="submit" :disabled="form.processing||busy||!ready||!form.confirmed||(needsPreview&&!form.digest)">Xác nhận nhập CSV</QButton>
</fieldset>
<div v-if="form.processing" class="qn-banner flex items-center gap-3" role="status" aria-live="polite"><span class="inline-block h-5 w-5 shrink-0 animate-spin rounded-full border-2 border-current border-r-transparent" aria-hidden="true"></span><div><strong>Đang nhập dữ liệu…</strong><p class="text-sm">Hệ thống đang xử lý{{previewTotal?' '+previewTotal+' dòng':''}}. Vui lòng không đóng trang hoặc gửi lại.</p></div></div>
</form>
</Modal>
</template>
