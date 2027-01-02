import { lazy, Suspense } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Routes, Route } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import './bootstrap';
import { AuthProvider } from './context/AuthContext';
import AdminRoute from './guards/AdminRoute';
import { ErrorBoundary, Loading, NotFound } from './shared/ui';
const Storefront = lazy(() => import('./pages/shop/Storefront'));
const Checkout = lazy(() => import('./pages/shop/Checkout'));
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
      <Route path="/" element={<Storefront/>}/>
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
