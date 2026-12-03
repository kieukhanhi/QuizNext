export type Kind='weighted'|'staged'|'matrix';
export type Rating={code:string;label:string;lower:number|null;attitude_lower:number|null};
export type Definition={kind:Kind|'';weights:{performance:number;knowledge:number;attitude:number;work:number};exemption:'block'|'redistribute'|'';retake:'latest'|'best'|'explicit'|'';attitude_basis:'actual'|'fixed_360'|'';rounding:{knowledge:number;work:number;final:number;mode:'half_up'|'down'|''};ratings:Rating[]};
export type ScoreInput={state:'ready'|'missing'|'exempt'|'disabled';score?:string|null;maximum?:number|null;id?:number;revision?:number;available?:{id:number;attempt_no:number;score:string}[]};
export type Calculation={state:string;missing:string[];final_score:string|null;work_score:string|null;rating_code:string|null;rating_label:string|null};
