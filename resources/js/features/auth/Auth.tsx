import { useState } from 'react';
import { Link, useLocation, useParams, useSearchParams } from 'react-router-dom';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import { ignored, mutate, get, ApiError } from '../../shared/api';
import { ErrorNotice, Loading } from '../../shared/ui';
import { AsyncForm, field, FieldErrorText } from '../../shared/forms';
import { useSession } from '../../shared/session';
import { cart } from '../catalog/contracts';
const loginSchema=z.object({email:z.email().max(255),password:z.string().min(1).max(72)});
const registrationSchema=loginSchema.extend({first_name:z.string().min(1).max(255),last_name:z.string().min(1).max(255),password:z.string().min(12).max(72),password_confirmation:z.string()}).refine(v=>v.password===v.password_confirmation,{path:['password_confirmation'],message:'Passwords must match.'});
export const providers=['google','github','facebook'] as const;
const redirect=z.object({redirect_url:z.url()});
export function socialRedirect(value:string) {
  const parsed=new URL(value);
  if(parsed.protocol!=='https:'||parsed.username||parsed.password||!['accounts.google.com','github.com','www.facebook.com','facebook.com'].includes(parsed.hostname)) throw new Error('Unexpected identity provider URL.');
  location.assign(parsed.href);
}
export default function Login() {
  const [registering,setRegistering]=useState(false);
  return <section className="panel"><h1>{registering?'Create account':'Sign in'}</h1>{registering?<Register/>:<SignIn/>}
    <p><button onClick={()=>setRegistering(!registering)}>{registering?'Already registered? Sign in':'Create an account'}</button></p></section>;
}
function applyFields<T extends 'email'|'password'|'first_name'|'last_name'|'password_confirmation'>(error:unknown,names:readonly T[],set:(name:T,error:{type:string;message:string})=>void) {
  if(error instanceof ApiError) names.forEach(name=>{const message=error.fields[name]?.[0];if(message)set(name,{type:'server',message});});
}
export function SignIn() {
  const {register,handleSubmit,setError,formState:{errors,isSubmitting}}=useForm<z.infer<typeof loginSchema>>({resolver:zodResolver(loginSchema)});
  const [failure,setFailure]=useState<unknown>(),[socialBusy,setSocialBusy]=useState(false),[mergeFailed,setMergeFailed]=useState(false);
  const loc=useLocation();const [params]=useSearchParams();
  const from=(loc.state as {from?:unknown}|null)?.from;
  const destination=typeof from==='string'&&/^\/(?:checkout|cart|account(?:\/orders\/\d+)?|admin(?:\/\w+)?)$/.test(from)?from:'/account';
  const submit=handleSubmit(async data=>{
    setFailure(undefined);setMergeFailed(false);
    try{await mutate(ignored,'post','/api/v1/login',data);
      try {const merged=await mutate(cart,'post','/api/v1/cart/merge');
        if(merged.merge_adjustments.length) { sessionStorage.setItem('laracom-merge-notice',JSON.stringify(merged.merge_adjustments));location.assign('/cart?merged=1');return; }
      } catch(e){setFailure(e);setMergeFailed(true);return;}
      location.assign(destination);
    } catch(e){setFailure(e);applyFields(e,['email','password'],setError);}
  });
  return <><form className="form-grid" onSubmit={submit} noValidate>
    <label>Email<input type="email" autoComplete="email" {...register('email')}/><FieldErrorText error={errors.email}/></label>
    <label>Password<input type="password" autoComplete="current-password" {...register('password')}/><FieldErrorText error={errors.password}/></label>
    <button disabled={isSubmitting}>Sign in</button><ErrorNotice error={failure??(params.has('error')?new Error('Social sign-in failed. Sign in with password to link an existing account.'):null)}/>
    {mergeFailed&&<a href="/cart">Signed in; open cart to recover the merge</a>}
    <Link to="/forgot-password">Forgot password?</Link>
  </form><div className="actions">{providers.map(p=><button key={p} disabled={socialBusy||isSubmitting} onClick={async()=>{setSocialBusy(true);try{socialRedirect((await get(redirect,'/api/v1/auth/'+p+'/redirect')).redirect_url);}catch(e){setFailure(e);setSocialBusy(false);}}}>Continue with {p}</button>)}</div></>;
}
function Register() {
  const [failure,setFailure]=useState<unknown>(),[success,setSuccess]=useState(false);
  const {register,handleSubmit,setError,formState:{errors,isSubmitting}}=useForm<z.infer<typeof registrationSchema>>({resolver:zodResolver(registrationSchema)});
  return success?<p role="status">Account created. Sign in and verify your email to checkout.</p>:<form className="form-grid" noValidate onSubmit={handleSubmit(async data=>{
    try{await mutate(ignored,'post','/api/v1/register',data);setSuccess(true);}catch(e){setFailure(e);applyFields(e,['email','password','first_name','last_name','password_confirmation'],setError);}
  })}>
    {(['first_name','last_name','email','password','password_confirmation'] as const).map(name=><label key={name}>{name.replaceAll('_',' ')}<input type={name.startsWith('password')?'password':name==='email'?'email':'text'} autoComplete={name.startsWith('password')?'new-password':name==='email'?'email':name==='first_name'?'given-name':'family-name'} {...register(name)}/><FieldErrorText error={errors[name]}/></label>)}
    <button disabled={isSubmitting}>Create account</button><ErrorNotice error={failure}/>
  </form>;
}
export function Recovery() {
  const {token}=useParams();const [params]=useSearchParams(); const [done,setDone]=useState(false);
  return <section className="panel"><h1>{token?'Reset password':'Recover account'}</h1>{done?<p role="status">{token?'Password reset. Sign in again.':'If the account exists, a reset link will be sent.'} <Link to="/login">Sign in</Link></p>:
    <AsyncForm label={token?'Reset password':'Send reset link'} action={async data=>{const email=field(data,'email');await mutate(ignored,'post',token?'/api/v1/reset-password':'/api/v1/forgot-password', token?{token,email,password:field(data,'password'),password_confirmation:field(data,'password_confirmation')}:{email});setDone(true);}}>
      <label>Email<input name="email" type="email" defaultValue={params.get('email')??''} required/></label>{token&&<><label>New password<input name="password" type="password" minLength={12} maxLength={72} autoComplete="new-password" required/></label><label>Confirm password<input name="password_confirmation" type="password" required autoComplete="new-password"/></label></>}
    </AsyncForm>}</section>;
}
export function VerifyEmail() {
  const session=useSession();
  return <section className="panel"><h1>Verify your email</h1>{session.isPending?<Loading/>:session.error?<ErrorNotice error={session.error}/>:session.data?.email_verified_at?<Link to="/account">Email verified. Continue to account</Link>:session.data?
    <><p>Check your inbox and follow the signed verification link.</p><AsyncForm label="Resend verification email" action={async()=>{await mutate(ignored,'post','/api/v1/email/verification-notification');}}/><button onClick={()=>session.refetch()}>Check verification</button></>:<Link to="/login">Sign in first</Link>}</section>;
}
