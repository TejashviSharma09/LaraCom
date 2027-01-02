import { lazy,Suspense,useEffect,useState } from 'react';
import { Link,useParams } from 'react-router-dom';
import { useQuery,useMutation } from '@tanstack/react-query';
import { useSession } from '../../shared/session';
import { envelope,get,mutate,ignored } from '../../shared/api';
import { ErrorNotice,Loading,Empty } from '../../shared/ui';
import { paymentStatus,order,formatTotal } from '../account/contracts';
import { initSession } from './contracts';
const Stripe=lazy(()=>import('./Gateways').then(m=>({default:m.StripeGateway})));
const Paypal=lazy(()=>import('./Gateways').then(m=>({default:m.PaypalGateway})));
const Razorpay=lazy(()=>import('./Gateways').then(m=>({default:m.RazorpayGateway})));
export default function Payment() {
  const {id}=useParams(),session=useSession(),valid=/^\d+$/.test(id??'');
  const [poll,setPoll]=useState(false);
  useEffect(()=>{if(location.search)history.replaceState(history.state,'',location.pathname);},[]);
  useEffect(()=>{if(!poll)return;const timer=setTimeout(()=>setPoll(false),120000);return()=>clearTimeout(timer);},[poll]);
  const status=useQuery({queryKey:['payment-status',session.data?.id,id],enabled:valid,queryFn:({signal})=>get(envelope(paymentStatus),'/api/v1/checkout/orders/'+id+'/payment',signal),refetchInterval:poll?3000:false});
  const detail=useQuery({queryKey:['order',session.data?.id,id],enabled:valid,queryFn:({signal})=>get(envelope(order),'/api/v1/orders/'+id,signal)});
  const initialize=useMutation({mutationFn:()=>mutate(envelope(initSession),'post','/api/v1/checkout/orders/'+id+'/payment'),onSettled:()=>status.refetch()});
  const cancel=useMutation({mutationFn:()=>mutate(ignored,'post','/api/v1/checkout/orders/'+id+'/cancel'),onSettled:()=>status.refetch()});
  if(!valid)return <Empty>Invalid order.</Empty>;
  if(status.isPending||detail.isPending)return <Loading/>;
  if(status.error||detail.error)return <ErrorNotice error={status.error??detail.error}/>;
  const p=status.data?.data,o=detail.data?.data;if(!p||!o)return null;
  const ready=p.status==='pending_payment'&&p.environment==='sandbox'&&p.payment_status==='ready';
  const client=initialize.data?.data;
  function refresh(){setPoll(true);void status.refetch();}
  return <section className="panel"><h1>Order #{id} — sandbox</h1><p>Authoritative total: {formatTotal(o)}</p><p role="status">Order: {p.status} · Payment: {p.payment_status}</p>
    <p>Only verified server-side provider evidence can mark this order paid. A browser callback is not proof of payment.</p>
    <ErrorNotice error={initialize.error??cancel.error}/>
    {p.status==='pending_payment'&&p.environment==='sandbox'&&['created','ready'].includes(p.payment_status)&&!client&&<button disabled={initialize.isPending||cancel.isPending} onClick={()=>initialize.mutate()}>{initialize.isPending?'Initializing…':'Initialize sandbox payment'}</button>}
    {p.status==='pending_payment'&&p.payment_status==='created'&&<button disabled={cancel.isPending||initialize.isPending} onClick={()=>{if(confirm('Cancel unstarted order and release reserved stock?'))cancel.mutate();}}>Cancel unstarted order</button>}
    {ready&&client&&client.amount_minor===o.total_minor&&<Suspense fallback={<Loading/>}>{client.gateway==='stripe'?<Stripe session={client} orderId={Number(id)} refresh={refresh}/>:client.gateway==='paypal'?<Paypal session={client} orderId={Number(id)} refresh={refresh}/>:<Razorpay session={client} orderId={Number(id)} refresh={refresh}/>}</Suspense>}
    {p.status==='pending_payment'&&!['ready','created'].includes(p.payment_status)&&<p className="notice">Processing or reconciliation required. Do not initiate another payment.</p>}
    <div className="actions"><button onClick={refresh}>Refresh local status {poll?'(polling)':''}</button><Link to={'/account/orders/'+id}>Order details</Link><Link to="/account">All orders</Link></div>
  </section>;
}
