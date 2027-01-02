import { useState } from 'react';
import { useQuery,useQueryClient } from '@tanstack/react-query';
import { can,get,mutate,ignored } from '../../shared/api';
import { useSession } from '../../shared/session';
import { AsyncForm,field,numberField } from '../../shared/forms';
import { ErrorNotice,Loading,Pager } from '../../shared/ui';
import { order,formatTotal } from '../account/contracts';
import { page } from '../catalog/contracts';
import { useOperationKey } from './shared';
import { Transfers } from './CatalogAdmin';
const states=['legacy_unverified','pending_payment','expired','payment_review','refunded','cancelled','paid'];
export default function OrdersAdmin() {
  const session=useSession(),cache=useQueryClient();const [status,setStatus]=useState(''),[current,setCurrent]=useState(1);
  const query=useQuery({queryKey:['staff-orders',session.data?.id,status,current],queryFn:({signal})=>get(page(order),'/api/v1/orders?'+new URLSearchParams({page:String(current),...(status?{status}:{})}),signal)});
  return <section><h2>Order management</h2><div className="panel"><label>Status<select value={status} onChange={e=>{setStatus(e.target.value);setCurrent(1);}}><option value="">All statuses</option>{states.map(s=><option key={s}>{s}</option>)}</select></label><ErrorNotice error={query.error}/>{query.isPending&&<Loading/>}
    {query.data?.data.map(o=><details key={o.id}><summary>#{o.id} · {o.status} · {formatTotal(o)}</summary><p>{o.shipping_address}</p><ul>{o.orderItems?.map(i=><li key={i.id}>{i.product_title} × {i.quantity}</li>)}</ul><OrderActions orderId={o.id} status={o.status} refresh={()=>cache.invalidateQueries({queryKey:['staff-orders']})}/></details>)}
    {query.data&&<Pager page={current} last={query.data.meta.last_page} change={setCurrent}/>}</div>
    {can(session.data,'export_orders')&&<Transfers kind="export"/>}</section>;
}
function OrderActions({orderId,status,refresh}:{orderId:number;status:string;refresh:()=>Promise<void>}) {
  const session=useSession(),operation=useOperationKey();
  if(status!=='paid')return null;
  return <>{can(session.data,'manage_refunds')&&<AsyncForm label="Request sandbox refund" action={async d=>{const body={amount_minor:numberField(d,'amount_minor'),reason:field(d,'reason')};
    if(!confirm('Request test refund of '+body.amount_minor+' minor units for order #'+orderId+'?'))throw new Error('Cancelled.');
    await mutate(ignored,'post','/api/v1/staff/orders/'+orderId+'/refunds',{...body,operation_key:operation({orderId,...body})});await refresh();
  }}><label>Refund amount (minor units)<input name="amount_minor" type="number" min={1} required/></label><label>Reason<input name="reason" required maxLength={200}/></label></AsyncForm>}
  {can(session.data,'manage_fulfillment')&&<AsyncForm label="Fulfill sandbox order" action={async()=>{if(!confirm('Mark this verified sandbox order fulfilled?'))throw new Error('Cancelled.');await mutate(ignored,'post','/api/v1/staff/orders/'+orderId+'/fulfill');await refresh();}}/>}</>;
}
