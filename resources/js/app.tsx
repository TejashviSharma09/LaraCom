import { lazy, Suspense } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Routes, Route } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import './bootstrap';
import { AuthProvider } from './context/AuthContext';
import AdminRoute from './guards/AdminRoute';
import { ErrorBoundary, Loading, NotFound, Layout } from './shared/ui';
const Catalog = lazy(() => import('./features/catalog/Catalog'));
const ProductDetail = lazy(() => import('./features/catalog/Catalog').then(m=>({default:m.ProductDetail})));
const Cart = lazy(() => import('./features/catalog/Cart'));
const Checkout = () => <div className="commerce content"><p>Checkout is temporarily unavailable while the sandbox flow is upgraded in Task 3.</p><a href="/cart">Return to cart</a></div>;
const Login = lazy(() => import('./pages/auth/Login'));
const PasswordRecovery = lazy(() => import('./pages/auth/PasswordRecovery'));
const VerifyEmail = lazy(() => import('./pages/auth/VerifyEmail'));
const Account = lazy(() => import('./pages/auth/Account'));
const OAuthCallback = lazy(() => import('./pages/auth/OAuthCallback'));
const AdminDashboard = lazy(() => import('./pages/admin/AdminDashboard'));
const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false, staleTime: 30_000 }, mutations: { retry: false } } });
export function App() {
  return <QueryClientProvider client={queryClient}><AuthProvider><BrowserRouter><ErrorBoundary><Suspense fallback={<Loading/>}>
    <Routes>
      <Route element={<Layout/>}><Route path="/" element={<Catalog/>}/><Route path="/products/:id" element={<ProductDetail/>}/><Route path="/cart" element={<Cart/>}/></Route>
      <Route path="/checkout" element={<Checkout/>}/>
      <Route path="/login" element={<Login/>}/>
      <Route path="/forgot-password" element={<PasswordRecovery/>}/>
      <Route path="/reset-password/:token" element={<PasswordRecovery/>}/>
      <Route path="/verify-email" element={<VerifyEmail/>}/>
      <Route path="/account" element={<Account/>}/>
      <Route path="/oauth-callback" element={<OAuthCallback/>}/>
      <Route path="/admin/*" element={<AdminRoute><AdminDashboard/></AdminRoute>}/>
      <Route path="*" element={<NotFound/>}/>
    </Routes>
  </Suspense></ErrorBoundary></BrowserRouter></AuthProvider></QueryClientProvider>;
}
const root = document.getElementById('app');
if (root) createRoot(root).render(<App/>);
