import { useState, useEffect } from 'react';
import { Link } from 'react-router-dom';
import { Empty, ErrorNotice, Loading } from '../../shared/ui';
import { useCart, useCartChange, useCartQuote } from './cart';
import { money, cart as cartSchema, adjustment } from './contracts';
import { z } from 'zod';
import { useSession } from '../../shared/session';
import { mutate } from '../../shared/api';
import { useMutation,useQueryClient } from '@tanstack/react-query';
export default function Cart() {
  const cart=useCart(), update=useCartChange(), quote=useCartQuote();
  const [method,setMethod]=useState('pickup');
  const session=useSession(),cache=useQueryClient();
  const [notice,setNotice]=useState<z.infer<typeof adjustment>[]>([]);
  useEffect(()=>{try{const raw=sessionStorage.getItem('laracom-merge-notice');if(raw){setNotice(z.array(adjustment).parse(JSON.parse(raw)));sessionStorage.removeItem('laracom-merge-notice');}}catch{/* ignore invalid UI notice */}},[]);
  const merge=useMutation({mutationFn:()=>mutate(cartSchema,'post','/api/v1/cart/merge'),onSuccess:async data=>{setNotice(data.merge_adjustments);quote.reset();await cache.invalidateQueries({queryKey:['cart']});}});
  if(cart.isPending)return <Loading/>;
  if(cart.error)return <ErrorNotice error={cart.error}/>;
  const items=cart.data?.data.items??[];
  return <section><h1>Your cart</h1>{session.data&&<button disabled={merge.isPending} onClick={()=>merge.mutate()}>Synchronize guest cart</button>}<ErrorNotice error={merge.error}/>{notice.map(a=><p role="status" key={a.variant_id}>Variant #{a.variant_id}: adjusted from {a.requested} to {a.accepted}.</p>)}{items.length===0?<Empty>Your cart is empty. <Link to="/">Browse products</Link></Empty>:<>
    <div className="panel"><div className="table-wrap"><table><thead><tr><th>Variant</th><th>Quantity</th><th>Action</th></tr></thead><tbody>{items.map(i=><tr key={i.variant_id}><td>#{i.variant_id}</td><td><select aria-label={'Quantity for variant '+i.variant_id} value={i.quantity} disabled={update.isPending} onChange={e=>{quote.reset();update.mutate({variant:i.variant_id,quantity:Number(e.target.value)});}}>{Array.from({length:20},(_,n)=><option key={n+1}>{n+1}</option>)}</select></td><td><button disabled={update.isPending} onClick={()=>{quote.reset();update.mutate({variant:i.variant_id,quantity:0});}}>Remove</button></td></tr>)}</tbody></table></div>
    <ErrorNotice error={update.error}/>
    {cart.data?.merge_adjustments.map(a=><p role="status" key={a.variant_id}>Variant #{a.variant_id}: adjusted from {a.requested} to {a.accepted} during merge.</p>)}</div>
    <div className="panel form-grid"><label>Delivery method<select value={method} onChange={e=>{setMethod(e.target.value);quote.reset();}}><option value="pickup">Pickup</option><option value="test_shipping">Test shipping</option></select></label>
      <button disabled={quote.isPending||update.isPending} onClick={()=>quote.mutate(method)}>Refresh server quote</button><ErrorNotice error={quote.error}/>
      {quote.data&&<div role="status">{quote.data.data.items.map(line=><p key={line.variant_id}>{line.title} × {line.quantity}: {money(line.total_minor)}</p>)}<strong>Estimated total: {money(quote.data.data.total_minor)}</strong><p>Not a payable invoice. Stock and prices are rechecked at checkout.</p></div>}
    </div><Link className="button" to="/checkout">Proceed to checkout</Link></>}</section>;
}
