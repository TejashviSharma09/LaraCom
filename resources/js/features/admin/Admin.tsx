import {lazy,Suspense} from 'react';
import {Link,Route,Routes} from 'react-router-dom';
import {useSession} from '../../shared/session';
import {can} from '../../shared/api';
import {Loading,NotFound} from '../../shared/ui';
const Catalog=lazy(()=>import('./CatalogAdmin'));
const Inventory=lazy(()=>import('./CatalogAdmin').then(m=>({default:m.Inventory})));
const Orders=lazy(()=>import('./OrdersAdmin'));
const Analytics=lazy(()=>import('./Analytics'));
const Settings=lazy(()=>import('./SettingsAdmin').then(m=>({default:m.SettingsAdmin})));
const Access=lazy(()=>import('./SettingsAdmin').then(m=>({default:m.AccessAdmin})));
export default function Admin() {
  const {data:user}=useSession();
  const tabs=[
    {path:'catalog',name:'Catalog',allowed:can(user,'edit_products'),content:<Catalog/>},
    {path:'inventory',name:'Inventory',allowed:can(user,'adjust_inventory'),content:<Inventory/>},
    {path:'orders',name:'Orders',allowed:can(user,'view_orders'),content:<Orders/>},
    {path:'analytics',name:'Analytics',allowed:can(user,'view_orders'),content:<Analytics/>},
    {path:'settings',name:'Settings',allowed:!!user?.is_administrator,content:<Settings/>},
    {path:'access',name:'Access control',allowed:!!user?.is_administrator,content:<Access/>}
  ];
  return <section><h1>Staff workspace</h1><nav className="panel actions" aria-label="Staff navigation">{tabs.filter(t=>t.allowed).map(t=><Link key={t.path} to={'/admin/'+t.path}>{t.name}</Link>)}</nav>
    <Suspense fallback={<Loading/>}><Routes><Route index element={<p>Choose an authorized operation.</p>}/>{tabs.map(t=><Route key={t.path} path={t.path} element={t.allowed?t.content:<p role="alert">Access denied.</p>}/>)}<Route path="*" element={<NotFound/>}/></Routes></Suspense></section>;
}
