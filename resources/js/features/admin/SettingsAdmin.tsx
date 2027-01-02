import { useState } from 'react';
import {useQuery,useQueryClient} from '@tanstack/react-query';
import {z} from 'zod';
import { envelope,get,mutate,ignored,id,profileSchema } from '../../shared/api';
import { useSession } from '../../shared/session';
import { AsyncForm,field,numberField } from '../../shared/forms';
import { ErrorNotice,Pager } from '../../shared/ui';
import { page } from '../catalog/contracts';
const setting=z.object({type:z.enum(['string','integer','locale','boolean']),version:z.number().int().nonnegative(),value:z.union([z.string(),z.number(),z.boolean()])});
export function SettingsAdmin() {
  const user=useSession(),cache=useQueryClient(),key=['staff-settings',user.data?.id];
  const query=useQuery({queryKey:key,queryFn:({signal})=>get(envelope(z.record(z.string(),setting)),'/api/v1/staff/settings',signal)});
  return <section className="panel"><h2>Versioned settings</h2><ErrorNotice error={query.error}/><button onClick={()=>query.refetch()}>Refresh settings</button>
    {Object.entries(query.data?.data??{}).map(([keyName,s])=><AsyncForm key={keyName+':'+s.version} label={'Save '+keyName} action={async d=>{const value=s.type==='boolean'?d.has('value'):s.type==='integer'?numberField(d,'value'):field(d,'value');await mutate(ignored,'patch','/api/v1/staff/settings/'+keyName,{value,version:s.version});await cache.invalidateQueries({queryKey:key});}}>
      <label>{keyName} (version {s.version}){s.type==='boolean'?<input name="value" type="checkbox" defaultChecked={Boolean(s.value)}/>:s.type==='locale'?<select name="value" defaultValue={String(s.value)}><option>en</option><option>hi</option><option>fr</option></select>:<input name="value" type={s.type==='integer'?'number':'text'} defaultValue={String(s.value)} required/>}</label>
    </AsyncForm>)}</section>;
}
const permission=z.object({id,name:z.string()});const role=z.object({id,name:z.string(),system_key:z.string().nullable(),permissions:z.array(permission)});
const userSchema=profileSchema.extend({role_id:id});
export function AccessAdmin() {
  const session=useSession(),cache=useQueryClient(),[current,setCurrent]=useState(1),uid=session.data?.id;
  const roles=useQuery({queryKey:['staff-roles',uid],queryFn:({signal})=>get(envelope(z.array(role)),'/api/v1/roles',signal)});
  const perms=useQuery({queryKey:['staff-permissions',uid],queryFn:({signal})=>get(envelope(z.array(permission)),'/api/v1/permissions',signal)});
  const users=useQuery({queryKey:['staff-users',uid,current],queryFn:({signal})=>get(page(userSchema),'/api/v1/users?page='+current,signal)});
  const refresh=()=>cache.invalidateQueries({queryKey:['staff-roles',uid]});
  const roleFields=(r?:z.infer<typeof role>)=><><label>Role name<input name="name" required defaultValue={r?.name}/></label><fieldset><legend>Permissions</legend>{perms.data?.data.map(p=><label key={p.id}><input type="checkbox" name="permissions" value={p.id} defaultChecked={r?.permissions.some(x=>x.id===p.id)}/>{p.name}</label>)}</fieldset></>;
  const body=(d:FormData)=>({name:field(d,'name'),permissions:d.getAll('permissions').map(Number)});
  return <section><div className="panel"><h2>Roles and permissions</h2><ErrorNotice error={roles.error??perms.error}/>{roles.data?.data.map(r=><details key={r.id}><summary>{r.name} {r.system_key?'(protected system role)':''}</summary>
    {r.system_key?<p>{r.permissions.map(p=>p.name).join(', ')}</p>:<><AsyncForm action={async d=>{await mutate(ignored,'put','/api/v1/roles/'+r.id,body(d));await refresh();}}>{roleFields(r)}</AsyncForm><AsyncForm label="Delete unused role" action={async()=>{if(!confirm('Delete custom role '+r.name+'?'))throw new Error('Cancelled.');await mutate(ignored,'delete','/api/v1/roles/'+r.id);await refresh();}}/></>}
  </details>)}{perms.isSuccess&&<AsyncForm label="Create custom role" reset action={async d=>{await mutate(ignored,'post','/api/v1/roles',body(d));await refresh();}}>{roleFields()}</AsyncForm>}</div>
    <div className="panel"><h2>Users and role assignment</h2><ErrorNotice error={users.error}/>{users.data?.data.map(u=><details key={u.id}><summary>{u.first_name} {u.last_name} — {u.email}</summary>
      {u.is_administrator||u.id===uid?<p>Protected account. Admin provisioning is CLI-only.</p>:<AsyncForm action={async d=>{if(!confirm('Change assigned role? Existing credentials may be revoked.'))throw new Error('Cancelled.');await mutate(ignored,'put','/api/v1/users/'+u.id,{role_id:numberField(d,'role_id')});await cache.invalidateQueries({queryKey:['staff-users',uid]});}}>
        <label>Role<select name="role_id" defaultValue={u.role_id}>{roles.data?.data.filter(r=>!r.system_key||r.system_key==='customer').map(r=><option key={r.id} value={r.id}>{r.name}</option>)}</select></label></AsyncForm>}
    </details>)}{users.data&&<Pager page={current} last={users.data.meta.last_page} change={setCurrent}/>}</div>
  </section>;
}
