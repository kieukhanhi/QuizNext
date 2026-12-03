export async function postJson<T>(url:string, data:unknown):Promise<T>{
    const token=document.cookie.split('; ').find(c=>c.startsWith('XSRF-TOKEN='));
    const response=await fetch(url,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','Accept':'application/json','X-XSRF-TOKEN':token?decodeURIComponent(token.slice('XSRF-TOKEN='.length)):'','X-Requested-With':'XMLHttpRequest'},body:JSON.stringify(data)});
    if(!response.ok){const body=await response.json().catch(()=>null) as {message?:string;errors?:Record<string,string[]>}|null;throw new Error(body?.errors?Object.values(body.errors).flat().join(' '):body?.message??'Không xử lý được yêu cầu.');}
    return await response.json() as T;
}
