import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Empty, ErrorNotice, Loading } from '../../shared/ui';
import { useCart, useCartChange, useCartQuote } from './cart';
import { money } from './contracts';
export default function Cart() {
  const cart=useCart(), update=useCartChange(), quote=useCartQuote();
  const [method,setMethod]=useState('pickup');
  if(cart.isPending)return <Loading/>;
  if(cart.error)return <ErrorNotice error={cart.error}/>;
  const items=cart.data?.data.items??[];
  return <section><h1>Your cart</h1>{items.length===0?<Empty>Your cart is empty. <Link to="/">Browse products</Link></Empty>:<>
    <div className="panel"><div className="table-wrap"><table><thead><tr><th>Variant</th><th>Quantity</th><th>Action</th></tr></thead><tbody>{items.map(i=><tr key={i.variant_id}><td>#{i.variant_id}</td><td><select aria-label={'Quantity for variant '+i.variant_id} value={i.quantity} disabled={update.isPending} onChange={e=>{quote.reset();update.mutate({variant:i.variant_id,quantity:Number(e.target.value)});}}>{Array.from({length:20},(_,n)=><option key={n+1}>{n+1}</option>)}</select></td><td><button disabled={update.isPending} onClick={()=>{quote.reset();update.mutate({variant:i.variant_id,quantity:0});}}>Remove</button></td></tr>)}</tbody></table></div>
    <ErrorNotice error={update.error}/>
    {cart.data?.merge_adjustments.map(a=><p role="status" key={a.variant_id}>Variant #{a.variant_id}: adjusted from {a.requested} to {a.accepted} during merge.</p>)}</div>
    <div className="panel form-grid"><label>Delivery method<select value={method} onChange={e=>{setMethod(e.target.value);quote.reset();}}><option value="pickup">Pickup</option><option value="test_shipping">Test shipping</option></select></label>
      <button disabled={quote.isPending||update.isPending} onClick={()=>quote.mutate(method)}>Refresh server quote</button><ErrorNotice error={quote.error}/>
      {quote.data&&<div role="status">{quote.data.data.items.map(line=><p key={line.variant_id}>{line.title} × {line.quantity}: {money(line.total_minor)}</p>)}<strong>Estimated total: {money(quote.data.data.total_minor)}</strong><p>Not a payable invoice. Stock and prices are rechecked at checkout.</p></div>}
    </div><Link className="button" to="/checkout">Proceed to checkout</Link></>}</section>;
}
