import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { useQuery,useMutation } from '@tanstack/react-query';
import { z } from 'zod';
import { useSession } from '../../shared/session';
import { envelope,get,mutate,id } from '../../shared/api';
import { ErrorNotice,Empty,Loading } from '../../shared/ui';
import { useCart,useCartQuote } from '../catalog/cart';
import { rawPage,money } from '../catalog/contracts';
import { address } from '../account/contracts';
import { gateway,checkoutKey,releaseCheckoutKey } from './contracts';
const createResponse=envelope(z.object({order:z.object({id}),payable:z.literal(false)}));
const draftSchema=z.object({first_name:z.string().trim().min(1).max(100),last_name:z.string().trim().min(1).max(100),shipping_address:z.string().trim().max(500),address_id:z.string(),shipping_method:z.enum(['pickup','test_shipping']),gateway});
export default function Checkout() {
  const session=useSession(),cart=useCart(),quote=useCartQuote(),navigate=useNavigate();
  const addresses=useQuery({queryKey:['addresses',session.data?.id],enabled:!!session.data,queryFn:({signal})=>get(rawPage(address),'/api/v1/addresses',signal)});
  const [first,setFirst]=useState(''),[last,setLast]=useState(''),[shipping,setShipping]=useState(''),[addressId,setAddressId]=useState(''),[method,setMethod]=useState<'pickup'|'test_shipping'>('pickup'),[provider,setProvider]=useState<z.infer<typeof gateway>>('stripe');
  const [frozen,setFrozen]=useState<Record<string,unknown>|null>(null),[failure,setFailure]=useState<unknown>();
  const create=useMutation({mutationFn:(body:Record<string,unknown>)=>mutate(createResponse,'post','/api/v1/checkout/orders',body),onSuccess:result=>{if(session.data)releaseCheckoutKey(session.data.id);navigate('/checkout/orders/'+result.data.order.id);}});
  if(!session.data)return <Loading/>;
  if(cart.isPending)return <Loading/>;
  if(cart.error)return <ErrorNotice error={cart.error}/>;
  const items=cart.data?.data.items??[];
  if(!items.length&&!frozen)return <Empty>Cart is empty. <Link to="/">Shop</Link> or <Link to="/account">recover an existing order</Link>.</Empty>;
  const user=session.data;
  function invalidate(){quote.reset();setFailure(undefined);}
  return <section><h1>Sandbox checkout</h1><p className="notice">Test payments only. No live charge or real customer data. Check existing orders before starting a new attempt.</p>
    <Link to="/account">Recover an existing order</Link>
    <form className="panel form-grid" onSubmit={e=>{e.preventDefault();if(create.isPending)return;setFailure(undefined);
      try {
        if(frozen){create.mutate(frozen);return;}
        if(!quote.data)throw new Error('Refresh and review the server quote first.');
        const d=draftSchema.parse({first_name:first||user.first_name,last_name:last||user.last_name,shipping_address:shipping,address_id:addressId,shipping_method:method,gateway:provider});
        if(!d.address_id&&!d.shipping_address)throw new Error('Choose a saved address or enter a test shipping address.');
        const quoted=quote.data.data.items.map(i=>({variant_id:i.variant_id,quantity:i.quantity}));
        if(JSON.stringify(quoted)!==JSON.stringify(items))throw new Error('Cart changed. Refresh the server quote.');
        const body={items:quoted,checkout_key:checkoutKey(user.id),first_name:d.first_name,last_name:d.last_name,shipping_method:d.shipping_method,gateway:d.gateway,...(d.address_id?{address_id:Number(d.address_id)}:{shipping_address:d.shipping_address})};
        setFrozen(body);create.mutate(body);
      }catch(e){setFailure(e);}
    }}>
      <fieldset disabled={!!frozen||create.isPending||quote.isPending} className="form-grid">
        <label>First name<input required maxLength={100} value={first||user.first_name} onChange={e=>{setFirst(e.target.value);invalidate();}}/></label>
        <label>Last name<input required maxLength={100} value={last||user.last_name} onChange={e=>{setLast(e.target.value);invalidate();}}/></label>
        <label>Saved address<select value={addressId} onChange={e=>{setAddressId(e.target.value);invalidate();}}><option value="">Enter test address</option>{addresses.data?.data.map(a=><option key={a.id} value={a.id}>{a.line1}, {a.city}</option>)}</select></label>
        <ErrorNotice error={addresses.error}/>
        {!addressId&&<label>Test shipping address<textarea required maxLength={500} value={shipping} onChange={e=>{setShipping(e.target.value);invalidate();}}/></label>}
        <label>Delivery<select value={method} onChange={e=>{setMethod(z.enum(['pickup','test_shipping']).parse(e.target.value));invalidate();}}><option value="pickup">Pickup</option><option value="test_shipping">Test shipping</option></select></label>
        <label>Sandbox gateway<select value={provider} onChange={e=>{setProvider(gateway.parse(e.target.value));invalidate();}}><option value="stripe">Stripe</option><option value="paypal">PayPal</option><option value="razorpay">Razorpay</option></select></label>
        <button type="button" onClick={()=>quote.mutate(method)}>Get server quote</button>
      </fieldset>
      <ErrorNotice error={quote.error??create.error??failure}/>
      {quote.data&&<div role="status">{quote.data.data.items.map(i=><p key={i.variant_id}>{i.title} × {i.quantity}: {money(i.total_minor)}</p>)}<p>Shipping {money(quote.data.data.shipping_minor??0)} · Tax {money(quote.data.data.tax_minor??0)}</p><strong>Estimated total {money(quote.data.data.total_minor)}</strong><p>Final amount is recalculated on the server before payment.</p></div>}
      <button disabled={create.isPending||!quote.data}>{create.isPending?'Creating order…':frozen?'Retry same order request':'Reserve stock and create order'}</button>
      {frozen&&create.error&&<p>Do not create another attempt blindly. Retry this exact request or inspect existing orders. If the server rejected the request without creating an order, reopen checkout from your cart after reviewing the error.</p>}
    </form></section>;
}
