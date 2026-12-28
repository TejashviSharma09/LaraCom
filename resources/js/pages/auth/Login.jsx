import React, { useState } from 'react';
import axios from 'axios';
import { useNavigate, useLocation, Link } from 'react-router-dom';
import { useAuth } from '../../context/AuthContext';
import { Lock, Mail, User, Loader2, ArrowLeft } from 'lucide-react';

export default function Login() {
    const { login, register } = useAuth();
    const navigate = useNavigate();
    const location = useLocation();

    const [isRegister, setIsRegister] = useState(false);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState(new URLSearchParams(location.search).has('error') ? 'Social sign-in failed. For an existing email, sign in with your password and link the provider in Account settings.' : '');

    const [form, setForm] = useState({
        first_name: '',
        last_name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const from = location.state?.from?.pathname || '/';

    const handleSubmit = async (e) => {
        e.preventDefault();
        setError('');
        setLoading(true);

        try {
            if (isRegister) await register(form);
            const profile = await login(form.email, form.password);
            navigate(profile.email_verified_at ? from : '/verify-email', { replace: true });
        } catch (err) {
            setError(err.response?.data?.message || err.message || 'Authentication failed. Please check your credentials.');
        } finally {
            setLoading(false);
        }
    };

    const handleSocialLogin = async provider => {
        setError('');
        setLoading(true);
        try {
            const { data } = await axios.get('/api/v1/auth/' + provider + '/redirect');
            window.location.assign(data.redirect_url);
        } catch (err) {
            setError(err.response?.data?.message || 'Could not start social sign-in.');
        } finally {
            setLoading(false);
        }
    };

    return (
        <div className="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-4">
            <div className="max-w-md w-full bg-slate-900 border border-slate-800 rounded-2xl p-8 space-y-6">
                <div className="flex items-center justify-between">
                    <Link to="/" className="text-xs text-slate-400 hover:text-white flex items-center gap-1.5">
                        <ArrowLeft className="w-3.5 h-3.5" /> Back to Store
                    </Link>
                    <span className="text-xs text-indigo-400 font-semibold">Laravel API v1</span>
                </div>

                <div>
                    <h1 className="text-2xl font-bold">
                        {isRegister ? 'Create an Account' : 'Welcome Back'}
                    </h1>
                    <p className="text-xs text-slate-400 mt-1">
                        {isRegister
                            ? 'Register to track orders and manage your profile.'
                            : 'Sign in to access your account or the Admin Portal.'}
                    </p>
                </div>

                {error && (
                    <div className="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-300 text-xs">
                        {error}
                    </div>
                )}

                <form onSubmit={handleSubmit} className="space-y-4">
                    {isRegister && (
                        <div className="grid grid-cols-2 gap-3">
                            <div className="relative">
                                <User className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                                <input
                                    required
                                    placeholder="First Name"
                                    value={form.first_name}
                                    onChange={(e) => setForm({ ...form, first_name: e.target.value })}
                                    className="w-full bg-slate-950 border border-slate-800 rounded-xl pl-10 pr-3 py-2.5 text-sm"
                                />
                            </div>
                            <input
                                required
                                placeholder="Last Name"
                                value={form.last_name}
                                onChange={(e) => setForm({ ...form, last_name: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2.5 text-sm"
                            />
                        </div>
                    )}

                    <div className="relative">
                        <Mail className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                        <input
                            required
                            type="email"
                            placeholder="Email Address"
                            value={form.email}
                            onChange={(e) => setForm({ ...form, email: e.target.value })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl pl-10 pr-4 py-2.5 text-sm"
                        />
                    </div>

                    <div className="relative">
                        <Lock className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                        <input
                            required
                            type="password"
                            placeholder="Password"
                            minLength={isRegister ? 12 : undefined}
                            value={form.password}
                            onChange={(e) => setForm({ ...form, password: e.target.value })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl pl-10 pr-4 py-2.5 text-sm"
                        />
                    </div>

                    {isRegister && (
                        <div className="relative">
                            <Lock className="w-4 h-4 text-slate-500 absolute left-3.5 top-1/2 -translate-y-1/2" />
                            <input
                                required
                                type="password"
                                placeholder="Confirm Password"
                                value={form.password_confirmation}
                                onChange={(e) => setForm({ ...form, password_confirmation: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl pl-10 pr-4 py-2.5 text-sm"
                            />
                        </div>
                    )}

                    <button
                        type="submit"
                        disabled={loading}
                        className="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-sm flex items-center justify-center gap-2 transition"
                    >
                        {loading && <Loader2 className="w-4 h-4 animate-spin" />}
                        <span>{isRegister ? 'Create Account' : 'Sign In'}</span>
                    </button>
                </form>

                {!isRegister && <Link to="/forgot-password" className="block text-center text-sm text-indigo-400">
                    Forgot password?
                </Link>}
                <div className="grid grid-cols-2 gap-2">
                    {[['google', 'Google'], ['github', 'GitHub'], ['facebook', 'Facebook'], ['linkedin-openid', 'LinkedIn']].map(([id, label]) =>
                        <button key={id} type="button" disabled={loading} onClick={() => handleSocialLogin(id)}
                            className="rounded-xl border border-slate-700 bg-slate-950 p-3 text-sm disabled:opacity-50">{label}</button>
                    )}
                </div>
                <p className="text-xs text-slate-400">If you already have an account, sign in first and link your provider from Account settings. Unverified provider emails cannot create accounts.</p>

                <div className="text-center text-xs text-slate-400">
                    {isRegister ? 'Already have an account?' : "Don't have an account?"}{' '}
                    <button
                        type="button"
                        onClick={() => setIsRegister(!isRegister)}
                        className="text-indigo-400 font-semibold hover:underline"
                    >
                        {isRegister ? 'Sign In' : 'Register'}
                    </button>
                </div>
            </div>
        </div>
    );
}