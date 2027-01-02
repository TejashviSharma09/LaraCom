import type { FieldError } from 'react-hook-form';
import { useState, type FormEvent, type ReactNode } from 'react';
import { ErrorNotice } from './ui';
export function FieldErrorText({error}:{error?:FieldError}) { return error?.message?<span role="alert" className="error">{error.message}</span>:null; }
export function AsyncForm({ children, action, label='Save', reset=false }: {children?:ReactNode; action:(data:FormData)=>Promise<void>; label?:string; reset?:boolean}) {
  const [busy,setBusy]=useState(false),[error,setError]=useState<unknown>(),[done,setDone]=useState(false);
  async function submit(e:FormEvent<HTMLFormElement>) {
    e.preventDefault();if(busy)return;const form=e.currentTarget;const data=new FormData(form);setBusy(true);setDone(false);setError(undefined);
    try {await action(data);setDone(true);if(reset)form.reset();} catch(e){setError(e);} finally{setBusy(false);}
  }
  return <form className="form-grid" onSubmit={submit}><fieldset disabled={busy} className="form-grid">{children}<button type="submit">{busy?'Working…':label}</button></fieldset><ErrorNotice error={error}/>{done&&<p role="status">Request completed.</p>}</form>;
}
export function field(data:FormData,name:string) { return String(data.get(name)??''); }
export function numberField(data:FormData,name:string) { return Number(field(data,name)); }
