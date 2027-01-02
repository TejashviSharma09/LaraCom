import {useMemo,useState} from 'react';
import {Elements,PaymentElement,useStripe,useElements} from '@stripe/react-stripe-js';
import {loadStripe} from '@stripe/stripe-js';
import {PayPalScriptProvider,PayPalButtons,usePayPalScriptReducer} from '@paypal/react-paypal-js';
import { mutate, ignored } from '../../shared/api';
import { ErrorNotice } from '../../shared/ui';
import type { PaymentSession } from './contracts';
type Props={session:PaymentSession;orderId:number;refresh:()=>void};
function StripeForm({orderId,refresh}:Omit<Props,'session'>) {
  const stripe=useStripe(),elements=useElements();const [busy,setBusy]=useState(false),[error,setError]=useState<unknown>();
  return <form className="form-grid" onSubmit={async e=>{e.preventDefault();if(!stripe||!elements||busy)return;setBusy(true);setError(undefined);try {
    const result=await stripe.confirmPayment({elements,confirmParams:{return_url:location.origin+'/checkout/orders/'+orderId},redirect:'if_required'});
    if(result.error)setError(new Error(result.error.message??'Stripe confirmation failed.'));
    refresh();
  }catch(e){setError(e);refresh();}finally{setBusy(false);}}}><PaymentElement/><button disabled={!stripe||!elements||busy}>Confirm Stripe test payment</button><ErrorNotice error={error}/></form>;
}
export function StripeGateway({session,orderId,refresh}:Props) {
  const key=import.meta.env.VITE_STRIPE_TEST_PUBLISHABLE_KEY;
  const stripe=useMemo(()=>typeof key==='string'&&key.startsWith('pk_test_')?loadStripe(key):null,[key]);
  if(!stripe||!session.client.client_secret)return <p role="alert">Configure a Stripe test publishable key.</p>;
  return <Elements stripe={stripe} options={{clientSecret:session.client.client_secret}}><StripeForm orderId={orderId} refresh={refresh}/></Elements>;
}
function PaypalButton({session,orderId,refresh}:Props) {
  const [{isPending,isRejected}]=usePayPalScriptReducer();const [error,setError]=useState<unknown>();
  return <>{isPending&&<p role="status">Loading PayPal…</p>}{isRejected&&<p role="alert">PayPal SDK unavailable.</p>}
    <PayPalButtons createOrder={async()=>{if(!session.client.order_id)throw new Error('Missing server order');return session.client.order_id;}}
      onApprove={async data=>{try{if(data.orderID!==session.client.order_id)throw new Error('Unexpected provider order.');await mutate(ignored,'post','/api/v1/checkout/orders/'+orderId+'/paypal/capture');}catch(e){setError(e);}finally{refresh();}}}
      onCancel={()=>{setError(new Error('Approval cancelled. Check the local order status.'));refresh();}} onError={()=>{setError(new Error('PayPal unavailable. Check local status before retrying.'));refresh();}}/><ErrorNotice error={error}/></>;
}
export function PaypalGateway(props:Props) {
  const clientId=props.session.client.paypal_client_id;
  if(!clientId||!props.session.client.order_id)return <p role="alert">Sandbox PayPal client is not configured.</p>;
  return <PayPalScriptProvider options={{clientId,currency:'USD',intent:'capture',environment:'sandbox'}}><PaypalButton {...props}/></PayPalScriptProvider>;
}
type RazorpayOptions={key:string;order_id:string;amount:number;currency:string;name:string;handler:()=>void;modal:{ondismiss:()=>void}};
type RazorpayInstance={open:()=>void;on:(event:string,handler:()=>void)=>void};
declare global {interface Window {Razorpay?:new(options:RazorpayOptions)=>RazorpayInstance}}
let loadingRazor:Promise<void>|undefined;
function loadRazor() {
  if(window.Razorpay)return Promise.resolve();
  if(!loadingRazor)loadingRazor=new Promise<void>((resolve,reject)=>{
    const script=document.createElement('script');script.src='https://checkout.razorpay.com/v1/checkout.js';script.async=true;
    script.onload=()=>resolve();script.onerror=()=>{script.remove();loadingRazor=undefined;reject(new Error('Razorpay SDK unavailable.'));};document.head.appendChild(script);
  });return loadingRazor;
}
export function RazorpayGateway({session,refresh}:Props) {
  const [busy,setBusy]=useState(false),[error,setError]=useState<unknown>();
  return <><button disabled={busy} onClick={async()=>{setBusy(true);setError(undefined);try{
    await loadRazor();const key=session.client.key,order_id=session.client.order_id;
    if(!window.Razorpay||!key?.startsWith('rzp_test_')||!order_id)throw new Error('Invalid sandbox configuration.');
    const done=()=>{setBusy(false);refresh();};
    const sdk=new window.Razorpay({key,order_id,amount:session.amount_minor,currency:session.currency,name:'LaraCom sandbox',handler:done,modal:{ondismiss:done}});
    sdk.on('payment.failed',()=>{setError(new Error('Test payment failed. Check local order status.'));done();});sdk.open();
  }catch(e){setError(e);setBusy(false);}}}>Open Razorpay test checkout</button><ErrorNotice error={error}/></>;
}
