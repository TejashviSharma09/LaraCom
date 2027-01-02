import { useEffect,useRef,useState } from 'react';
import { useQuery, keepPreviousData } from '@tanstack/react-query';
import c3 from 'c3';
import 'c3/c3.css';
import { z } from 'zod';
import { envelope,get } from '../../shared/api';
import { ErrorNotice,Loading } from '../../shared/ui';
import { money } from '../catalog/contracts';
const labeled=z.object({label:z.string(),value:z.number().int().nonnegative()});
const report=z.object({currency:z.literal('USD'),timezone:z.literal('UTC'),environment:z.enum(['live','sandbox']),daily:z.array(z.object({day:z.string(),gross_minor:z.number(),refund_minor:z.number(),net_minor:z.number()})),states:z.array(labeled),gateways:z.array(labeled),products:z.array(labeled)});
type Labeled=z.infer<typeof labeled>;
export function SeriesChart({labels,columns,kind='bar'}:{labels:string[];columns:[string,...number[]][];kind?:'bar'|'line'}) {
  const el=useRef<HTMLDivElement>(null),chart=useRef<ReturnType<typeof c3.generate>|null>(null);
  useEffect(()=>{
    if(!el.current)return;
    chart.current=c3.generate({bindto:el.current,data:{columns:[],type:kind},axis:{x:{type:'category',tick:{multiline:false,fit:true,culling:{max:6}}}},size:{height:260},transition:{duration:0},tooltip:{show:false}});
    const observer=typeof ResizeObserver==='undefined'?null:new ResizeObserver(()=>chart.current?.resize());observer?.observe(el.current);
    return()=>{observer?.disconnect();chart.current?.destroy();chart.current=null;};
  },[kind]);
  useEffect(()=>{chart.current?.categories(labels);chart.current?.load({columns});},[columns,labels]);
  return <div aria-hidden="true" ref={el}/>;
}
function CountChart({title,rows}:{title:string;rows:Labeled[]}) {
  return <section className="panel"><h2>{title}</h2><SeriesChart labels={rows.map(r=>r.label)} columns={[[title,...rows.map(r=>r.value)]]}/><table><thead><tr><th>Category</th><th>Count</th></tr></thead><tbody>{rows.map(r=><tr key={r.label}><td>{r.label}</td><td>{r.value}</td></tr>)}</tbody></table>{!rows.length&&<p>No matching records.</p>}</section>;
}
const end=new Date().toISOString().slice(0,10),start=new Date(Date.now()-29*86400000).toISOString().slice(0,10);
export default function Analytics() {
  const [from,setFrom]=useState(start),[to,setTo]=useState(end),[mode,setMode]=useState<'live'|'sandbox'>('live');
  const [filter,setFilter]=useState({from:start,to:end,environment:'live',currency:'USD',timezone:'UTC'});
  const query=useQuery({queryKey:['staff-analytics',filter],placeholderData:keepPreviousData,queryFn:({signal})=>get(envelope(report),'/api/v1/staff/analytics?'+new URLSearchParams(filter),signal)});
  const r=query.data?.data;
  return <section><h2>Commerce analytics</h2><form className="panel form-grid" onSubmit={e=>{e.preventDefault();setFilter({from,to,environment:mode,currency:'USD',timezone:'UTC'});}}>
    <label>From (UTC)<input type="date" required value={from} onChange={e=>setFrom(e.target.value)}/></label><label>To (UTC)<input type="date" required min={from} value={to} onChange={e=>setTo(e.target.value)}/></label>
    <label>Environment<select value={mode} onChange={e=>setMode(z.enum(['live','sandbox']).parse(e.target.value))}><option value="live">Verified live</option><option value="sandbox">Sandbox / synthetic test only</option></select></label><button>Apply filters (max 90 days)</button>
    </form><ErrorNotice error={query.error}/>{query.isPending&&<Loading/>}{r&&<><p className="notice">{r.environment==='sandbox'?'SYNTHETIC TEST DATA — NOT REAL REVENUE':'Verified live payment cohort'} · USD · UTC · order creation dates, current confirmed refunds.</p>
      <section className="panel"><h2>Gross and net after refunds</h2><SeriesChart kind="line" labels={r.daily.map(d=>d.day)} columns={ [['Gross USD',...r.daily.map(d=>d.gross_minor/100)],['Net USD',...r.daily.map(d=>d.net_minor/100)]] }/>
      <div className="table-wrap"><table><thead><tr><th>UTC day</th><th>Gross</th><th>Refunds</th><th>Net</th></tr></thead><tbody>{r.daily.map(d=><tr key={d.day}><td>{d.day}</td><td>{money(d.gross_minor)}</td><td>{money(d.refund_minor)}</td><td>{money(d.net_minor)}</td></tr>)}</tbody></table></div></section>
      <CountChart title="Order states" rows={r.states}/><CountChart title="Confirmed payments by gateway" rows={r.gateways}/><CountChart title="Top product snapshots by units" rows={r.products}/>
    </>}</section>;
}
