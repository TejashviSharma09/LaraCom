import React from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter, Routes, Route } from 'react-router-dom';
import './bootstrap';

import OAuthCallback from './pages/auth/OAuthCallback';
import PasswordRecovery from './pages/auth/PasswordRecovery';
import VerifyEmail from './pages/auth/VerifyEmail';
import Account from './pages/auth/Account';

import { AuthProvider } from './context/AuthContext';
import AdminRoute from './guards/AdminRoute';
import Storefront from './pages/shop/Storefront';
import Checkout from './pages/shop/Checkout';
import Login from './pages/auth/Login';
import AdminDashboard from './pages/admin/AdminDashboard'; // Paste your Canvas Dashboard code in this file

function App() {
    return (
        <AuthProvider>
            <BrowserRouter>
                <Routes>
                    {/* Public E-Commerce Storefront & Checkout */}
                    <Route path="/" element={<Storefront />} />
                    <Route path="/checkout" element={<Checkout />} />
                    <Route path="/login" element={<Login />} />
                    <Route path="/forgot-password" element={<PasswordRecovery />} />
                    <Route path="/reset-password/:token" element={<PasswordRecovery />} />
                    <Route path="/verify-email" element={<VerifyEmail />} />
                    <Route path="/account" element={<Account />} />

                    <Route path="/oauth-callback" element={<OAuthCallback />} />

                    {/* Protected Role-Based Admin Dashboard */}
                    <Route
                        path="/admin/*"
                        element={
                            <AdminRoute>
                                <AdminDashboard />
                            </AdminRoute>
                        }
                    />
                </Routes>
            </BrowserRouter>
        </AuthProvider>
    );
}

createRoot(document.getElementById('app')).render(<App />);