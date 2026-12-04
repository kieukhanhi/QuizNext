<script setup lang="ts">
import { computed, ref, watch, nextTick, onBeforeUnmount } from 'vue';
import { Link, usePage, router } from '@inertiajs/vue3';
import Icon from '../components/shared/Icon.vue';
import QButton from '../components/shared/QButton.vue';
defineProps<{ title:string }>();
const page=usePage();
type Identity={login:string;canRead:boolean;canManage:boolean;canIdentity:boolean;canProfile:boolean;canEvaluation:boolean;canQuestionBank:boolean;canQuizManage:boolean;canQuizTake:boolean;canAssessmentManage:boolean;canAssessment:boolean;canPerformance:boolean;canScoringManage:boolean;canWorkflowManage:boolean;canScoringRead:boolean;canPassportManage:boolean;canPassport:boolean;canNotificationManage:boolean;canSupport:boolean;canReporting:boolean};
const identity=computed(()=>page.props.identity as Identity|undefined);
const status=computed(()=>typeof page.props.status==='string'?page.props.status:'');
const mobile=ref(false);
const menu=ref<HTMLButtonElement|null>(null);
const close=ref<HTMLButtonElement|null>(null);
const sidebar=ref<HTMLElement|null>(null);
let previousOverflow='';
const links=computed(()=>[
{label:'Không gian làm việc',href:'/workspace',icon:'home',show:true},
{label:'Trung tâm nhập dữ liệu',href:'/admin/import-center',icon:'layers',show:identity.value?.canManage||identity.value?.canIdentity||identity.value?.canQuestionBank||identity.value?.canQuizManage||identity.value?.canAssessmentManage||identity.value?.canScoringManage||identity.value?.canWorkflowManage||identity.value?.canPassportManage||identity.value?.canNotificationManage},
{label:'Dữ liệu gốc',href:'/admin/catalogs',icon:'layers',show:identity.value?.canManage},
{label:'Danh sách nhân viên',href:'/admin/employees',icon:'users',show:identity.value?.canRead},
{label:'Tuyến quản lý',href:'/admin/manager-links',icon:'users',show:identity.value?.canManage},
{label:'Tài khoản & Phân quyền',href:'/admin/accounts',icon:'shield',show:identity.value?.canIdentity},
{label:'Kỳ đánh giá',href:'/evaluations',icon:'calendar',show:identity.value?.canEvaluation},
{label:'Chủ đề câu hỏi',href:'/question-bank/categories',icon:'layers',show:identity.value?.canQuestionBank},
{label:'Ngân hàng câu hỏi',href:'/question-bank',icon:'layers',show:identity.value?.canQuestionBank},
{label:'Tổ chức thi',href:'/quiz/exams',icon:'clipboard',show:identity.value?.canQuizManage},
{label:'Bài thi của tôi',href:'/quiz',icon:'clipboard',show:identity.value?.canQuizTake},
{label:'Bộ tiêu chí thái độ',href:'/assessment/templates',icon:'layers',show:identity.value?.canAssessmentManage},
{label:'Đánh giá thái độ',href:'/assessment',icon:'clipboard',show:identity.value?.canAssessment},
{label:'Hiệu suất kinh doanh',href:'/performance',icon:'clipboard',show:identity.value?.canPerformance},
{label:'Quy tắc tính điểm',href:'/scoring/rules',icon:'layers',show:identity.value?.canScoringManage},
{label:'Luồng phê duyệt',href:'/scoring/workflows',icon:'shield',show:identity.value?.canWorkflowManage},
{label:'Kết quả tổng hợp',href:'/scoring/results',icon:'clipboard',show:identity.value?.canScoringRead},
{label:'Cấu hình H&S Passport',href:'/passport/catalog',icon:'layers',show:identity.value?.canPassportManage},
{label:'H&S Passport',href:'/passport',icon:'clipboard',show:identity.value?.canPassport},
{label:'Thông báo',href:'/notifications',icon:'clock',show:true},
{label:'Quản lý thông báo',href:'/notifications/manage',icon:'layers',show:identity.value?.canNotificationManage},
{label:'Trợ giúp & Phản hồi',href:'/support',icon:'clipboard',show:identity.value?.canSupport},
{label:'Báo cáo & Phân tích',href:'/reports',icon:'clipboard',show:identity.value?.canReporting},
{label:'Lịch sử thao tác',href:'/admin/audit',icon:'clock',show:identity.value?.canIdentity||identity.value?.canManage},
{label:'Hồ sơ cá nhân',href:'/profile',icon:'users',show:identity.value?.canProfile},
].filter(x=>x.show));
async function openMenu(){previousOverflow=document.body.style.overflow;mobile.value=true;document.body.style.overflow='hidden';await nextTick();close.value?.focus();}
function closeMenu(focus=true){if(!mobile.value)return;mobile.value=false;document.body.style.overflow=previousOverflow;if(focus)void nextTick(()=>menu.value?.focus());}
function trap(e:KeyboardEvent){if(!mobile.value)return;if(e.key==='Escape'){e.preventDefault();closeMenu();return;}if(e.key!=='Tab')return;const items=Array.from(sidebar.value?.querySelectorAll<HTMLElement>('a[href],button:not([disabled])')??[]).filter(x=>x.getClientRects().length>0);const first=items[0],last=items[items.length-1];if(!first||!last)return;if(e.shiftKey&&document.activeElement===first){e.preventDefault();last.focus();}else if(!e.shiftKey&&document.activeElement===last){e.preventDefault();first.focus();}}
watch(()=>page.url,()=>closeMenu(false));onBeforeUnmount(()=>closeMenu(false));
</script>
<template><a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:bg-white focus:p-3">Chuyển đến nội dung</a><div class="qn-shell" @keydown="trap"><button v-if="mobile" class="qn-overlay" aria-label="Đóng menu nền" tabindex="-1" @click="closeMenu()"/><aside ref="sidebar" id="workspace-navigation" :class="['qn-sidebar',{open:mobile}]"><div class="qn-between px-1"><Link href="/workspace" class="qn-brand"><span class="qn-brand-mark">Q</span><span>QuizNext<small>COMPETENCY PLATFORM</small></span></Link><button ref="close" type="button" class="qn-mobile-only p-1" aria-label="Đóng menu" @click="closeMenu()"><Icon name="close"/></button></div><nav class="flex-1 mt-4" aria-label="Menu nghiệp vụ"><p class="qn-nav-group">Organization &amp; Identity</p><Link v-for="item in links" :key="item.href" :href="item.href" :aria-current="page.url.split('?')[0]===item.href?'page':undefined" class="qn-nav-link"><Icon :name="item.icon" :size="18"/>{{item.label}}</Link></nav><p class="mt-5 border-t border-white/15 pt-4 px-2 text-xs text-slate-300">QuizNext · Bước 13 / 15</p></aside><div class="qn-workspace" :inert="mobile"><header class="qn-header"><div class="qn-row"><button ref="menu" class="qn-mobile-only qn-button secondary" type="button" aria-label="Mở menu" aria-controls="workspace-navigation" :aria-expanded="mobile" @click="openMenu"><Icon name="menu"/></button><strong>{{title}}</strong></div><div class="qn-row"><span class="qn-hide-small text-sm">{{identity?.login}}</span><QButton variant="secondary" @click="router.post('/logout')">Đăng xuất</QButton></div></header><main id="main-content" class="qn-content" tabindex="-1"><div v-if="status" class="qn-banner" role="status">{{status}}</div><slot/></main></div></div></template>