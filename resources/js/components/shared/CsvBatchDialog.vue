<script setup lang="ts">
import {computed,ref} from 'vue';
import {useForm} from '@inertiajs/vue3';
import Modal from './Modal.vue';
import QButton from './QButton.vue';
import FieldErrors from './FieldErrors.vue';
const props=defineProps<{kinds:string[]}>();
const specs:Record<string,{label:string;header:string;help:string;update:boolean}>={"units":{"label":"Phòng ban / Đơn vị","header":"code,name,state,parent_code","help":"Đơn vị cha phải có trước; để trống nếu không có.","update":true},"positions":{"label":"Chức danh","header":"code,name,state","help":"state: active hoặc inactive.","update":true},"groups":{"label":"Nhóm nhân viên","header":"code,name,state,level","help":"level: số nguyên hoặc để trống.","update":true},"employees":{"label":"Nhân viên đầy đủ","header":"code,full_name,employment_status,unit_code,position_code,group_code,location","help":"Mã danh mục đã tồn tại và đang hoạt động. Ô trống sẽ bỏ liên kết khi cập nhật.","update":true},"managers":{"label":"Tuyến quản lý","header":"employee_code,manager_code,relation_type","help":"Quan hệ có hiệu lực từ lúc nhập; không phải lịch sử. relation_type: team_leader, sales_supervisor, regional_manager.","update":false},"accounts":{"label":"Tài khoản nhân viên","header":"employee_code,login,email,verified","help":"Email phải được xác minh (verified=1); không nhập mật khẩu hoặc quyền. Tài khoản chờ đặt mật khẩu.","update":false},"cycles":{"label":"Kỳ đánh giá","header":"code,name,starts_at,ends_at,components","help":"Ngày giờ dạng YYYY-MM-DDTHH:mm theo múi giờ nghiệp vụ; components là JSON lịch thành phần.","update":false},"participants":{"label":"Người tham gia","header":"cycle_code,employee_code","help":"Chỉ kỳ nháp; dùng mã kỳ và mã nhân viên.","update":false},"categories":{"label":"Chủ đề câu hỏi","header":"code,name","help":"Tạo chủ đề mới.","update":false},"exams":{"label":"Đề thi nháp","header":"cycle_code,code,name,group_code,duration_minutes,opens_at,closes_at,rules","help":"rules là mảng JSON gồm category_id,difficulty,question_count; chỉ lưu nháp.","update":false},"criteria":{"label":"Bộ tiêu chí thái độ","header":"code,name,criteria","help":"criteria là mảng JSON gồm prompt,weight,scale. Chỉ nhập cấu hình đã duyệt; xác nhận nhập sẽ công bố bộ tiêu chí.","update":false},"assignments":{"label":"Phân công thái độ","header":"participant_id,template_version_id,reviewer_id","help":"Dùng ID từ màn hình nghiệp vụ.","update":false},"passport-tasks":{"label":"Nhiệm vụ Passport","header":"code,name,description,note,feedback_required,assigned_admin_id,group_ids","help":"group_ids là mảng JSON ID nhóm. Xác nhận nhập sẽ công bố nhiệm vụ đã duyệt.","update":false},"passport-periods":{"label":"Đợt Passport","header":"year,period_no,name,starts_at,ends_at,minimum_confirmed,reminder_days,approval_reference,task_version_ids","help":"task_version_ids là mảng JSON ID phiên bản nhiệm vụ; đợt nháp.","update":false},"help":{"label":"Nội dung trợ giúp","header":"title,body,group_ids","help":"group_ids là mảng JSON ID nhóm; lưu nháp.","update":false},"scoring":{"label":"Quy tắc tính điểm","header":"code,name,definition","help":"definition là JSON theo biểu mẫu quy tắc; không công bố hoặc áp dụng công thức.","update":false},"workflows":{"label":"Luồng phê duyệt","header":"code,name,steps","help":"steps là mảng JSON, ví dụ [\"review\",\"approve\"]; lưu nháp.","update":false},"notification":{"label":"Mẫu thông báo","header":"code,revision,subject,body","help":"revision là phiên bản hiện tại (0 nếu mới); lưu nháp, không gửi thông báo.","update":false}};
const open=ref(false);
const kind=ref(props.kinds[0]??'');
const spec=computed(()=>specs[kind.value]);
const form=useForm({file:null as File|null,confirmed:false,update_existing:false,current_password:''});
const fileKey=ref(0);
function reset(){form.reset();form.clearErrors();fileKey.value++;}
function start(){kind.value=props.kinds[0]??'';reset();open.value=true;}
function selectFile(e:Event){form.file=(e.target as HTMLInputElement).files?.[0]??null;form.confirmed=false;form.clearErrors();}
function save(){if(!spec.value||!form.file||!form.confirmed)return;form.post('/admin/csv/'+kind.value,{forceFormData:true,preserveScroll:true,onSuccess:()=>{open.value=false;reset();},onFinish:()=>form.reset('current_password')});}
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
<label v-if="spec.update" class="qn-row"><input v-model="form.update_existing" type="checkbox"/> Cập nhật bản ghi trùng mã (mặc định chỉ thêm mới)</label>
<div v-if="kind==='accounts'" class="qn-field"><label>Mật khẩu quản trị hiện tại (không lưu trong CSV)</label><input v-model="form.current_password" type="password" autocomplete="current-password" class="qn-input" required/></div>
<label class="qn-row"><input v-model="form.confirmed" type="checkbox" required/> Tôi đã kiểm tra dữ liệu và đồng ý thực hiện thao tác trên.</label>
<FieldErrors :errors="form.errors"/>
<QButton type="submit" :disabled="form.processing||!form.file||!form.confirmed">{{form.processing?'Đang nhập…':'Xác nhận nhập CSV'}}</QButton>
</form>
</Modal>
</template>
