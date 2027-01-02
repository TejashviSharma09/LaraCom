import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useQuery,useQueryClient } from '@tanstack/react-query';
import { z } from 'zod';
import { envelope,get,mutate,ignored,id,ApiError } from '../../shared/api';
import { ErrorNotice,Loading,Pager,Empty } from '../../shared/ui';
import { AsyncForm,field } from '../../shared/forms';
import { useSession } from '../../shared/session';
import { page,rawPage,localeSchema,cart } from '../catalog/contracts';
import { address,order,formatTotal,paymentStatus } from './contracts';
import { providers,socialRedirect } from '../auth/Auth';
export default function Account() {
  const session=useSession(),cache=useQueryClient();const user=session.data;
  const [mergeNote,setMergeNote]=useState('');
  if(!user)return null;
  return <section><h1>Account</h1><div className="panel"><h2>Your profile</h2>
    <AsyncForm action={async data=>{const email=field(data,'email');await mutate(ignored,'put','/api/v1/user/info',{first_name:field(data,'first_name'),last_name:field(data,'last_name'),email,...(email!==user.email?{current_password:field(data,'current_password')}:{})});if(email!==user.email){location.assign('/login');return;}await session.refetch();}}>
      <label>First name<input name="first_name" defaultValue={user.first_name} required maxLength={255}/></label><label>Last name<input name="last_name" defaultValue={user.last_name} required maxLength={255}/></label>
      <label>Email<input name="email" type="email" defaultValue={user.email} required/></label><label>Current password (for email changes)<input name="current_password" type="password" autoComplete="current-password"/></label>
    </AsyncForm></div>
    <div className="panel"><h2>Password</h2><AsyncForm label="Change password" action={async data=>{await mutate(ignored,'put','/api/v1/user/password',{current_password:field(data,'current_password'),password:field(data,'password'),password_confirmation:field(data,'password_confirmation')});location.assign('/login');}}>
      <label>Current password<input name="current_password" type="password" required autoComplete="current-password"/></label><label>New password<input name="password" type="password" required minLength={12} maxLength={72} autoComplete="new-password"/></label><label>Confirm password<input name="password_confirmation" type="password" required autoComplete="new-password"/></label>
    </AsyncForm></div>
    <div className="panel"><h2>Language and cart</h2><AsyncForm label="Save preferred language" action={async data=>{const locale=localeSchema.parse(field(data,'locale'));await mutate(ignored,'put','/api/v1/user/locale',{locale});await cache.invalidateQueries({queryKey:['catalog']});await session.refetch();}}>
      <label>Preferred language<select name="locale" defaultValue={user.locale??'en'}><option value="en">English</option><option value="hi">हिन्दी</option><option value="fr">Français</option></select></label>
    </AsyncForm><AsyncForm label="Merge guest cart" action={async()=>{const result=await mutate(cart,'post','/api/v1/cart/merge');await cache.invalidateQueries({queryKey:['cart']});setMergeNote(result.merge_adjustments.map(a=>'Variant '+a.variant_id+': '+a.requested+' → '+a.accepted).join('; ')||'Cart synchronized.');}}/>{mergeNote&&<p role="status">{mergeNote}</p>}</div>
    <Addresses userId={user.id}/><Social userId={user.id}/><Phone/><Orders userId={user.id}/>
  </section>;
}
function Addresses({userId}:{userId:number}) {
  const key=['addresses',userId];const cache=useQueryClient(),list=useQuery({queryKey:key,queryFn:({signal})=>get(rawPage(address),'/api/v1/addresses',signal)});
  const refresh=()=>cache.invalidateQueries({queryKey:key});
  const addressFields=(a?:z.infer<typeof address>)=><>{(['line1','line2','city','region','postal_code'] as const).map(n=><label key={n}>{n.replaceAll('_',' ')}<input name={n} defaultValue={a?.[n]??''} required={n!=='line2'} pattern={n==='postal_code'?'[0-9]{5}(-[0-9]{4})?':undefined}/></label>)}<p>Country: United States (current sandbox address rules)</p></>;
  const payload=(d:FormData)=>({line1:field(d,'line1'),line2:field(d,'line2')||null,city:field(d,'city'),region:field(d,'region'),postal_code:field(d,'postal_code'),country:'US'});
  return <div className="panel"><h2>Saved addresses</h2><ErrorNotice error={list.error}/>{list.isPending&&<Loading/>}
    {list.data?.data.map(a=><details key={a.id}><summary>{a.line1}, {a.city}</summary>
      <AsyncForm label="Update address" action={async d=>{await mutate(ignored,'put','/api/v1/addresses/'+a.id,payload(d));await refresh();}}>{addressFields(a)}</AsyncForm>
      <AsyncForm label="Delete address" action={async()=>{if(!confirm('Delete this saved address?'))throw new Error('Cancelled.');await mutate(ignored,'delete','/api/v1/addresses/'+a.id);await refresh();}}/>
    </details>)}
    <h3>Add an address</h3><AsyncForm reset action={async d=>{await mutate(ignored,'post','/api/v1/addresses',payload(d));await refresh();}}>{addressFields()}</AsyncForm></div>;
}
function Social({userId}:{userId:number}) {
  const cache=useQueryClient();const key=['social',userId];
  const list=useQuery({queryKey:key,queryFn:({signal})=>get(envelope(z.array(z.object({id,provider:z.string()}))),'/api/v1/user/social-accounts',signal)});
  return <div className="panel"><h2>Social sign-in methods</h2><ErrorNotice error={list.error}/>{list.data?.data.map(a=><AsyncForm key={a.id} label={'Unlink '+a.provider} action={async d=>{await mutate(ignored,'delete','/api/v1/user/social-accounts/'+a.id,{current_password:field(d,'current_password')});await cache.invalidateQueries({queryKey:key});}}><label>Current password<input name="current_password" type="password" required/></label></AsyncForm>)}
    <AsyncForm label="Link provider" action={async d=>{const p=z.enum(providers).parse(field(d,'provider'));const data=await mutate(z.object({redirect_url:z.url()}),'post','/api/v1/user/social-accounts/'+p+'/link',{current_password:field(d,'current_password')});socialRedirect(data.redirect_url);}}>
      <label>Provider<select name="provider">{providers.map(p=><option key={p}>{p}</option>)}</select></label><label>Current password<input name="current_password" type="password" required/></label>
    </AsyncForm></div>;
}
function Phone() {
  const [challenge,setChallenge]=useState('');return <div className="panel"><h2>Sandbox phone verification</h2>
    <AsyncForm label="Send test code" action={async d=>{const result=await mutate(envelope(z.object({challenge_id:z.uuid()})),'post','/api/v1/user/phone/challenge',{phone:field(d,'phone'),consent:d.has('consent')});setChallenge(result.data.challenge_id);}}>
      <label>Test phone (E.164)<input name="phone" type="tel" placeholder="+1…" pattern="\+[1-9][0-9]{7,14}" required/></label><label><input name="consent" type="checkbox" required/> Consent to receive sandbox code</label>
    </AsyncForm>{challenge&&<AsyncForm label="Verify test code" action={async d=>{await mutate(ignored,'post','/api/v1/user/phone/verify',{challenge_id:challenge,code:field(d,'code')});setChallenge('');}}><label>Six-digit code<input name="code" inputMode="numeric" pattern="[0-9]{6}" autoComplete="one-time-code" required/></label></AsyncForm>}
    <AsyncForm label="Save WhatsApp preference" action={async d=>{await mutate(ignored,'put','/api/v1/user/phone/whatsapp-preference',{opt_in:d.has('opt_in')});}}><label><input name="opt_in" type="checkbox"/> Opt in to sandbox messages</label></AsyncForm></div>;
}
function Orders({userId}:{userId:number}) {
  const [current,setCurrent]=useState(1);const query=useQuery({queryKey:['my-orders',userId,current],queryFn:({signal})=>get(page(order),'/api/v1/user/orders?page='+current,signal)});
  return <div className="panel"><h2>Order history</h2><ErrorNotice error={query.error}/>{query.isPending&&<Loading/>}{query.data&&<>{query.data.data.length?query.data.data.map(o=><p key={o.id}><Link to={'/account/orders/'+o.id}>Order #{o.id}</Link> — {o.status} — {formatTotal(o)}</p>):<Empty>No orders yet.</Empty>}<Pager page={current} last={query.data.meta.last_page} change={setCurrent}/></>}</div>;
}
export function OrderDetail() {
  const {id}=useParams();const session=useSession();const valid=/^\d+$/.test(id??'');
  const query=useQuery({queryKey:['order',session.data?.id,id],enabled:valid,queryFn:({signal})=>get(envelope(order),'/api/v1/orders/'+id,signal)});
  const payment=useQuery({queryKey:['payment-status',session.data?.id,id],enabled:valid&&query.isSuccess,queryFn:async({signal})=>{try{return (await get(envelope(paymentStatus),'/api/v1/checkout/orders/'+id+'/payment',signal)).data;}catch(e){if(e instanceof ApiError&&e.status===404)return null;throw e;}}});
  if(!valid)return <Empty>Invalid order.</Empty>;
  if(query.isPending)return <Loading/>;
  if(query.error)return <ErrorNotice error={query.error}/>;
  const o=query.data?.data;if(!o)return null;
  return <section className="panel"><Link to="/account">Back to account</Link><h1>Order #{o.id}</h1><p>Status: {payment.data?.status??o.status}</p><p>Total: {formatTotal(o)}</p><p>Shipping: {o.shipping_address}</p><ul>{o.orderItems?.map(i=><li key={i.id}>{i.product_title} × {i.quantity}</li>)}</ul>
    <ErrorNotice error={payment.error}/>{payment.data&&<><p>Payment: {payment.data.payment_status} ({payment.data.environment})</p><p>Fulfillment: {payment.data.fulfillment_status??'Not fulfilled'}</p>{payment.data.refunds.map(r=><p key={r.reference}>Refund {r.reference}: {r.status}</p>)}<button onClick={()=>payment.refetch()}>Refresh status</button>
    {payment.data.status==='pending_payment'&&<Link className="button" to={'/checkout/orders/'+o.id}>Continue sandbox payment</Link>}</>}</section>;
}
