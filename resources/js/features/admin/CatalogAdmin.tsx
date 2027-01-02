import { useState } from 'react';
import { useQuery,useQueryClient } from '@tanstack/react-query';
import { z } from 'zod';
import { envelope,get,mutate,ignored,id,can } from '../../shared/api';
import { useSession } from '../../shared/session';
import { AsyncForm,field,numberField } from '../../shared/forms';
import { ErrorNotice,Loading,Pager } from '../../shared/ui';
import { page,rawPage,product,taxonomy } from '../catalog/contracts';
import { useOperationKey } from './shared';
const inventorySchema=z.object({on_hand:z.number(),reserved:z.number(),available:z.number()});
export default function CatalogAdmin() {
  const [current,setCurrent]=useState(1),[selected,setSelected]=useState<number|null>(null);
  const cache=useQueryClient(),session=useSession(),uid=session.data?.id;
  const key=['staff-products',uid];
  const list=useQuery({queryKey:[...key,current],queryFn:({signal})=>get(page(product),'/api/v1/catalog/staff/products?page='+current,signal)});
  const refresh=async()=>{await Promise.all([cache.invalidateQueries({queryKey:key}),cache.invalidateQueries({queryKey:['staff-product',uid]}),cache.invalidateQueries({queryKey:['catalog']}),cache.invalidateQueries({queryKey:['product']})]);};
  return <section><h2>Catalog management</h2><ErrorNotice error={list.error}/>{list.isPending&&<Loading/>}
    <div className="panel"><h3>Create draft product</h3><ProductForm refresh={refresh}/></div>
    {list.data&&<div className="panel"><div className="table-wrap"><table><thead><tr><th>ID</th><th>Title</th><th>Status</th><th>Manage</th></tr></thead><tbody>{list.data.data.map(p=><tr key={p.id}><td>{p.id}</td><td>{p.title}</td><td>{p.status}</td><td><button onClick={()=>setSelected(p.id)}>Edit</button></td></tr>)}</tbody></table></div><Pager page={current} last={list.data.meta.last_page} change={setCurrent}/></div>}
    {selected!==null&&<ProductEditor key={selected} productId={selected} refresh={refresh}/>}
    <Taxonomy kind="brands"/><Taxonomy kind="categories"/><Attributes/>
    {can(session.data,'adjust_inventory')&&<Inventory/>}
    <Transfers kind="import"/>
  </section>;
}
type Product=z.infer<typeof product>;
function ProductForm({p,refresh}:{p?:Product;refresh:()=>Promise<void>}) {
  return <AsyncForm label={p?'Save product':'Create draft'} reset={!p} action={async d=>{let image=field(d,'image');const file=d.get('upload');
    if(file instanceof File&&file.size){const fd=new FormData();fd.set('image',file);image=(await mutate(z.object({url:z.string()}),'post','/api/v1/upload',fd)).url;}
    const category_ids=field(d,'categories').split(',').filter(s=>s.trim()).map(Number);
    const body={title:field(d,'title'),description:field(d,'description'),image,price:field(d,'price'),brand_id:field(d,'brand_id')?numberField(d,'brand_id'):null,category_ids};
    await mutate(ignored,p?'put':'post',p?'/api/v1/products/'+p.id:'/api/v1/products',body);await refresh();}}>
    <label>Title<input name="title" defaultValue={p?.title} required maxLength={255}/></label><label>Description<textarea name="description" defaultValue={p?.description} required maxLength={10000}/></label>
    <label>USD price<input name="price" type="number" step=".01" min=".01" defaultValue={p?.price} required/></label>
    <label>Image URL<input name="image" defaultValue={p?.image} placeholder="HTTPS or existing uploaded image"/></label><label>Or upload JPEG/PNG/WebP (max 4 MB)<input name="upload" type="file" accept="image/jpeg,image/png,image/webp"/></label>
    <label>Brand ID (optional)<input name="brand_id" type="number" min={1} defaultValue={p?.brand?.id}/></label><label>Category IDs (comma-separated)<input name="categories" defaultValue={p?.categories?.map(c=>c.id).join(',')}/></label>
  </AsyncForm>;
}
function ProductEditor({productId,refresh}:{productId:number;refresh:()=>Promise<void>}) {
  const user=useSession();const query=useQuery({queryKey:['staff-product',user.data?.id,productId],queryFn:({signal})=>get(envelope(product),'/api/v1/catalog/staff/products/'+productId,signal)});
  if(query.isPending)return <Loading/>;
  if(query.error)return <ErrorNotice error={query.error}/>;
  const p=query.data?.data;if(!p)return null;
  const path='/api/v1/catalog/products/'+p.id;
  return <div className="panel"><h3>Product #{p.id} — {p.title}</h3>{p.status==='archived'?<p>Archived; history is retained.</p>:<>
    <ProductForm p={p} refresh={refresh}/>
    <AsyncForm label="Change lifecycle state" action={async d=>{const status=field(d,'status');if(!confirm('Change product to '+status+'?'))throw new Error('Cancelled.');await mutate(ignored,'patch',path+'/status',{status});await refresh();}}><label>State<select name="status" defaultValue={p.status}><option value="draft">Draft</option><option value="published">Published</option><option value="archived">Archived</option></select></label></AsyncForm>
    <h3>Variants</h3>{p.variants?.map(v=><details key={v.id}><summary>#{v.id} {v.sku} — {v.availability}</summary>{v.option_ids.length===0?<p>Default variant; edit base product price.</p>:<AsyncForm action={async d=>{await mutate(ignored,'patch',path+'/variants/'+v.id,{price_minor:numberField(d,'price_minor'),active:d.has('active')});await refresh();}}><label>Minor units<input type="number" name="price_minor" min={1} defaultValue={v.price_minor} required/></label><label><input type="checkbox" name="active" defaultChecked={v.active}/> Active</label></AsyncForm>}</details>)}
    <AsyncForm label="Add variant" reset action={async d=>{await mutate(ignored,'post',path+'/variants',{sku:field(d,'sku'),price_minor:numberField(d,'price_minor'),option_ids:field(d,'options').split(',').map(Number)});await refresh();}}>
      <label>SKU<input name="sku" required pattern="[A-Z0-9]+(-[A-Z0-9]+)*"/></label><label>Price in minor units<input name="price_minor" type="number" min={1} required/></label><label>Option IDs (one per attribute, comma separated)<input name="options" required/></label>
    </AsyncForm>
    <h3>Translations</h3><AsyncForm label="Save localized text" action={async d=>{await mutate(ignored,'put',path+'/translations/'+field(d,'locale'),{name:field(d,'name'),description:field(d,'description')});await refresh();}}><label>Locale<select name="locale"><option>en</option><option>hi</option><option>fr</option></select></label><label>Title<input name="name" required/></label><label>Description<textarea name="description"/></label></AsyncForm>
    <h3>Media</h3>{p.media?.map(m=><AsyncForm key={m.id} label={'Remove image '+m.id} action={async()=>{if(!confirm('Remove this media?'))throw new Error('Cancelled.');await mutate(ignored,'delete',path+'/media/'+m.id);await refresh();}}/>)}
    <AsyncForm label="Upload media" reset action={async d=>{const file=d.get('image');if(!(file instanceof File)||!file.size)throw new Error('Select an image.');await mutate(ignored,'post',path+'/media',d);await refresh();}}><label>Media image<input name="image" type="file" accept="image/jpeg,image/png,image/webp" required/></label><label>Position<input name="position" type="number" min={0} defaultValue={0}/></label></AsyncForm>
  </>}</div>;
}
function Taxonomy({kind}:{kind:'brands'|'categories'}) {
  const [current,setCurrent]=useState(1);const cache=useQueryClient(),query=useQuery({queryKey:[kind,current],queryFn:({signal})=>get(rawPage(taxonomy.extend({parent_id:id.nullable().optional()})),'/api/v1/'+kind+'?page='+current,signal)});
  const refresh=async()=>{await cache.invalidateQueries({queryKey:[kind]});await cache.invalidateQueries({queryKey:['catalog']});};
  const payload=(d:FormData)=>({name:field(d,'name'),slug:field(d,'slug'),...(kind==='categories'?{parent_id:field(d,'parent_id')?numberField(d,'parent_id'):null}:{})});
  const fields=(r?:z.infer<typeof taxonomy>&{parent_id?:number|null})=><><label>Name<input name="name" required defaultValue={r?.name}/></label><label>Slug<input name="slug" required defaultValue={r?.slug} readOnly={!!r}/></label>{kind==='categories'&&<label>Parent ID (optional)<input name="parent_id" type="number" min={1} defaultValue={r?.parent_id??''}/></label>}</>;
  return <div className="panel"><h3>{kind}</h3><ErrorNotice error={query.error}/>{query.data?.data.map(r=><details key={r.id}><summary>#{r.id} {r.name}</summary>
    <AsyncForm action={async d=>{await mutate(ignored,'put','/api/v1/'+kind+'/'+r.id,payload(d));await refresh();}}>{fields(r)}</AsyncForm>
    <AsyncForm label="Archive" action={async()=>{if(!confirm('Archive this taxonomy entry?'))throw new Error('Cancelled.');await mutate(ignored,'delete','/api/v1/'+kind+'/'+r.id);await refresh();}}/>
  </details>)}{query.data&&<Pager page={current} last={query.data.last_page} change={setCurrent}/>}
  <AsyncForm label={'Create '+kind.slice(0,-1)} reset action={async d=>{await mutate(ignored,'post','/api/v1/'+kind,payload(d));await refresh();}}>{fields()}</AsyncForm></div>;
}
const attr=z.object({id,name:z.string(),options:z.array(z.object({id,name:z.string()}))});
function Attributes() {
  const cache=useQueryClient(),[current,setCurrent]=useState(1),query=useQuery({queryKey:['attributes',current],queryFn:({signal})=>get(rawPage(attr),'/api/v1/attributes?page='+current,signal)});
  const fields=<><label>Name<input name="name" required/></label><label>Code<input name="code" required pattern="[a-z0-9\-]+"/></label></>;
  const data=(d:FormData)=>({name:field(d,'name'),code:field(d,'code')});
  return <div className="panel"><h3>Attributes and options</h3><ErrorNotice error={query.error}/>{query.data?.data.map(a=><details key={a.id}><summary>#{a.id} {a.name}</summary><ul>{a.options.map(o=><li key={o.id}>#{o.id} {o.name}</li>)}</ul>
    <AsyncForm label="Add option" reset action={async d=>{await mutate(ignored,'post','/api/v1/attributes/'+a.id+'/options',data(d));await cache.invalidateQueries({queryKey:['attributes']});}}>{fields}</AsyncForm></details>)}
    {query.data&&<Pager page={current} last={query.data.last_page} change={setCurrent}/>}<AsyncForm label="Create attribute" reset action={async d=>{await mutate(ignored,'post','/api/v1/attributes',data(d));await cache.invalidateQueries({queryKey:['attributes']});}}>{fields}</AsyncForm></div>;
}
export function Inventory() {
  const [variant,setVariant]=useState(0),[search,setSearch]=useState(0);const operation=useOperationKey();const cache=useQueryClient(),user=useSession();
  const query=useQuery({queryKey:['inventory',user.data?.id,variant],enabled:variant>0,queryFn:({signal})=>get(envelope(inventorySchema.nullable()),'/api/v1/catalog/inventory/'+variant,signal)});
  return <div className="panel"><h3>Inventory</h3><form className="form-grid" onSubmit={e=>{e.preventDefault();setVariant(search);}}><label>Variant ID<input type="number" min={1} value={search||''} required onChange={e=>setSearch(Number(e.target.value))}/></label><button>Look up stock</button></form><ErrorNotice error={query.error}/>
    {variant>0&&<><p>{query.data?.data?('On hand: '+query.data.data.on_hand+' · Reserved: '+query.data.data.reserved+' · Available: '+query.data.data.available):'No stock record or still loading.'}</p>
    <AsyncForm key={variant} label="Adjust stock" action={async d=>{const body={delta:numberField(d,'delta'),reason:field(d,'reason'),note:field(d,'note')||null};if(!confirm('Apply stock adjustment of '+body.delta+'?'))throw new Error('Cancelled.');await mutate(ignored,'post','/api/v1/catalog/inventory/'+variant+'/adjust',{...body,operation_key:operation({variant,...body})});await query.refetch();await cache.invalidateQueries({queryKey:['product']});}}><label>Delta (negative or positive)<input name="delta" type="number" required/></label><label>Reason<select name="reason"><option>opening</option><option>receipt</option><option>correction</option></select></label><label>Note<input name="note" maxLength={255}/></label></AsyncForm></>}</div>;
}
export function Transfers({kind}:{kind:'import'|'export'}) {
  const [transfer,setTransfer]=useState<number|null>(null);const op=useOperationKey();const user=useSession();
  const schema=envelope(z.object({id,status:z.string()}));
  const query=useQuery({queryKey:['transfer',user.data?.id,transfer],enabled:transfer!==null,queryFn:({signal})=>get(schema,'/api/v1/staff/transfers/'+transfer,signal)});
  return <div className="panel"><h3>{kind==='import'?'Batch CSV draft import':'Private order CSV export'}</h3><AsyncForm label={'Queue '+kind} action={async d=>{
    const file=d.get('file');const fingerprint=file instanceof File?Array.from(new Uint8Array(await crypto.subtle.digest('SHA-256',await file.arrayBuffer()))).join(','):'export';
    d.set('operation_key',op({kind,fingerprint}));const result=await mutate(schema,'post','/api/v1/staff/transfers/'+kind,d);setTransfer(result.data.id);
  }}>{kind==='import'&&<label>CSV (title,description,image,price)<input name="file" type="file" accept=".csv,text/csv" required/></label>}</AsyncForm>
    <AsyncForm label="Recover transfer by ID" action={async d=>{setTransfer(numberField(d,'transfer'));}}><label>Transfer ID<input name="transfer" type="number" min={1} required/></label></AsyncForm><ErrorNotice error={query.error}/>
    {query.data&&<><p>#{query.data.data.id}: {query.data.data.status}</p><button onClick={()=>query.refetch()}>Refresh status</button>
    {kind==='export'&&query.data.data.status==='completed'&&<a href={'/api/v1/staff/transfers/'+transfer+'/download'}>Download CSV</a>}
    {kind==='import'&&<a href={'/api/v1/staff/transfers/'+transfer+'/errors'}>Download errors</a>}</>}
  </div>;
}
