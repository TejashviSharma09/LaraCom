import { lazy, Suspense } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Routes, Route } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import './bootstrap';
import { AuthProvider } from './context/AuthContext';
import AdminRoute from './guards/AdminRoute';
import { ErrorBoundary, Loading, NotFound, Layout, RequireSession } from './shared/ui';
const Catalog = lazy(() => import('./features/catalog/Catalog'));
const ProductDetail = lazy(() => import('./features/catalog/Catalog').then(m=>({default:m.ProductDetail})));
const Cart = lazy(() => import('./features/catalog/Cart'));
const Checkout = lazy(() => import('./features/checkout/Checkout'));
const Payment = lazy(() => import('./features/checkout/Payment'));
const Login = lazy(() => import('./features/auth/Auth'));
const PasswordRecovery = lazy(() => import('./features/auth/Auth').then(m=>({default:m.Recovery})));
const VerifyEmail = lazy(() => import('./features/auth/Auth').then(m=>({default:m.VerifyEmail})));
const Account = lazy(() => import('./features/account/Account'));
const OrderDetail = lazy(() => import('./features/account/Account').then(m=>({default:m.OrderDetail})));
const AdminDashboard = lazy(() => import('./pages/admin/AdminDashboard'));
const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false, staleTime: 30_000 }, mutations: { retry: false } } });
export function App() {
  return <QueryClientProvider client={queryClient}><AuthProvider><BrowserRouter><ErrorBoundary><Suspense fallback={<Loading/>}>
    <Routes>
      <Route element={<Layout/>}><Route path="/" element={<Catalog/>}/><Route path="/products/:id" element={<ProductDetail/>}/><Route path="/cart" element={<Cart/>}/>

      <Route path="/login" element={<Login/>}/>
      <Route path="/forgot-password" element={<PasswordRecovery/>}/>
      <Route path="/reset-password/:token" element={<PasswordRecovery/>}/>
      <Route path="/verify-email" element={<VerifyEmail/>}/>
      <Route element={<RequireSession/>}>
        <Route path="/account" element={<Account/>}/>
        <Route path="/account/orders/:id" element={<OrderDetail/>}/>
        <Route path="/checkout" element={<Checkout/>}/>
        <Route path="/checkout/orders/:id" element={<Payment/>}/>
      </Route>
      </Route>
      <Route path="/admin/*" element={<AdminRoute><AdminDashboard/></AdminRoute>}/>
      <Route path="*" element={<NotFound/>}/>
    </Routes>
  </Suspense></ErrorBoundary></BrowserRouter></AuthProvider></QueryClientProvider>;
}
const root = document.getElementById('app');
if (root) createRoot(root).render(<App/>);
