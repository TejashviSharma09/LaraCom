import { useEffect, useState } from 'react';
import { Link, useSearchParams, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { envelope, get } from '../../shared/api';
import { ErrorNotice, Empty, Loading, Pager } from '../../shared/ui';
import { localeSchema, page, rawPage, product, taxonomy, safeImage, money } from './contracts';
import { useCart, useCartChange } from './cart';
import { useSession } from '../../shared/session';

const stringPage = (value:string|null) => Math.min(1000,Math.max(1,Math.floor(Number(value)||1)));
const positive = (value:string|null) => /^\d+$/.test(value??'') && Number(value)>0 ? value : null;
export default function Catalog() {
  const [params,setParams]=useSearchParams(); const session=useSession(); const locale=localeSchema.catch('en').parse(params.get('locale')??session.data?.locale);
  const current=stringPage(params.get('page')), search=params.get('search')?.slice(0,100)??'';
  const [draft,setDraft]=useState(search);
  useEffect(()=>{setDraft(search);},[search]);
  const category=positive(params.get('category_id')), brand=positive(params.get('brand_id'));
  const sort=['newest','price_asc','price_desc'].includes(params.get('sort')??'') ? params.get('sort')! : 'newest';
  useEffect(()=>{
    if(draft===search) return;
    const timer=setTimeout(()=>setParams(old=>{const next=new URLSearchParams(old); if(draft.trim()) next.set('search',draft.trim()); else next.delete('search');next.delete('page');return next;},{replace:true}),350);
    return ()=>clearTimeout(timer);
  },[draft,search,setParams]);
  const filters=new URLSearchParams({locale,sort,page:String(current)});
  if(search)filters.set('search',search); if(category)filters.set('category_id',category); if(brand)filters.set('brand_id',brand);
  const list=useQuery({queryKey:['catalog',filters.toString()],queryFn:({signal})=>get(page(product),'/api/v1/products?'+filters,signal)});
  const categories=useQuery({queryKey:['categories',locale],queryFn:({signal})=>get(rawPage(taxonomy),'/api/v1/categories?locale='+locale,signal)});
  const brands=useQuery({queryKey:['brands'],queryFn:({signal})=>get(rawPage(taxonomy),'/api/v1/brands',signal)});
  function change(key:string,value:string) { setParams(old=>{const next=new URLSearchParams(old); if(value)next.set(key,value);else next.delete(key);if(key!=='page')next.delete('page');return next;}); }
  return <section><h1>{({en:'Shop',hi:'दुकान',fr:'Boutique'})[locale]}</h1>
    <div className="panel cards">
      <label>Search products<input value={draft} maxLength={100} onChange={e=>setDraft(e.target.value)}/></label>
      <label>Category<select value={category??''} onChange={e=>change('category_id',e.target.value)}><option value="">All categories</option>{categories.data?.data.map(c=><option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
      <label>Brand<select value={brand??''} onChange={e=>change('brand_id',e.target.value)}><option value="">All brands</option>{brands.data?.data.map(c=><option key={c.id} value={c.id}>{c.name}</option>)}</select></label>
      <label>Sort<select value={sort} onChange={e=>change('sort',e.target.value)}><option value="newest">Newest</option><option value="price_asc">Price low to high</option><option value="price_desc">Price high to low</option></select></label>
      <label>Language<select value={locale} onChange={e=>change('locale',e.target.value)}><option value="en">English</option><option value="hi">हिन्दी</option><option value="fr">Français</option></select></label>
    </div><ErrorNotice error={categories.error??brands.error??list.error}/>
    {list.isPending?<Loading/>:list.data&&<><div className="cards">{list.data.data.map(p=><article key={p.id} className="panel">
      {safeImage(p.image)&&<img className="product-image" src={safeImage(p.image)} width={320} height={240} loading="lazy" decoding="async" alt={p.title}/>}
      <h2><Link to={'/products/'+p.id+'?locale='+locale}>{p.title}</Link></h2><p>From {money(Math.round(Number(p.price)*100),locale)}</p>
      <p>{p.brand?.name}</p><Link to={'/products/'+p.id+'?locale='+locale}>View options</Link>
    </article>)}</div>{!list.data.data.length&&<Empty>No products match these filters.</Empty>}
      <Pager page={current} last={list.data.meta.last_page} change={value=>change('page',String(value))}/></>}
  </section>;
}
export function ProductDetail() {
  const {id}=useParams();const [params]=useSearchParams();const locale=localeSchema.catch('en').parse(params.get('locale'));
  const detail=useQuery({queryKey:['product',id,locale],queryFn:({signal})=>get(envelope(product),'/api/v1/products/'+id+'?locale='+locale,signal),enabled:/^\d+$/.test(id??'')});
  const cart=useCart(), update=useCartChange();
  const [selected,setSelected]=useState(''),[quantity,setQuantity]=useState(1);
  if(!/^\d+$/.test(id??''))return <Empty>Invalid product.</Empty>;
  if(detail.isPending)return <Loading/>;
  if(detail.error)return <ErrorNotice error={detail.error}/>;
  const p=detail.data?.data;if(!p)return null;
  const available=p.variants?.filter(v=>v.availability==='in_stock')??[];
  const variant=available.find(v=>String(v.id)===selected)??available[0];
  const existing=cart.data?.data.items.find(i=>i.variant_id===variant?.id)?.quantity??0;
  return <section className="panel"><Link to={'/?locale='+locale}>Back to shop</Link><h1>{p.title}</h1><div className="cards">
    <div>{safeImage(p.image)&&<img className="product-image" src={safeImage(p.image)} alt={p.title} width={640} height={480}/>}
      {p.media?.map(m=>safeImage(m.url)&&<img key={m.id} className="product-image" src={safeImage(m.url)} alt={p.title} loading="lazy"/>)}</div>
    <div className="form-grid"><p>{p.description}</p>{variant?<><label>Variant<select value={variant.id} onChange={e=>setSelected(e.target.value)}>{available.map(v=><option key={v.id} value={v.id}>{v.sku} — {money(v.price_minor,locale)}</option>)}</select></label>
      <label>Quantity<input type="number" min={1} max={20} value={quantity} onChange={e=>setQuantity(Number(e.target.value))}/></label>
      <button disabled={!cart.isSuccess||update.isPending||!Number.isInteger(quantity)||quantity<1||quantity+existing>20} onClick={()=>update.mutate({variant:variant.id,quantity:existing+quantity})}>Add to cart</button>
      {update.isSuccess&&<p role="status">Cart updated. <Link to="/cart">View cart</Link></p>}
      <ErrorNotice error={cart.error??update.error}/></>:<Empty>Currently out of stock.</Empty>}</div>
    </div></section>;
}
