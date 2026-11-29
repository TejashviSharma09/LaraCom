import React, { useState } from 'react';
import { useNavigate, useLocation, Link } from 'react-router-dom';
import axios from 'axios';
import { useAuth } from '../../context/AuthContext';
import { Lock, Mail, User, Loader2, ArrowLeft } from 'lucide-react';

export default function Login() {
    const { login, register } = useAuth();
    const navigate = useNavigate();
    const location = useLocation();

    const [isRegister, setIsRegister] = useState(false);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');

    const [form, setForm] = useState({
        first_name: '',
        last_name: '',
        email: '',
        password: '',
        password_confirm: '',
    });

    const from = location.state?.from?.pathname || '/';

    const handleSubmit = async (e) => {
        e.preventDefault();
        setError('');
        setLoading(true);

        try {
            if (isRegister) {
                await register(form);
                await login(form.email, form.password);
            } else {
                await login(form.email, form.password);
            }
            navigate(from, { replace: true });
        } catch (err) {
            setError(err.response?.data?.message || 'Authentication failed. Please check your credentials.');
        } finally {
            setLoading(false);
        }
    };

    const handleSocialLogin = async (provider) => {
        try {
            const res = await axios.get(`/api/v1/auth/${provider}/redirect`);
            if (res.data?.redirect_url) {
                window.location.href = res.data.redirect_url;
            }
        } catch {
            setError(`Configure ${provider.toUpperCase()} keys in .env to enable OAuth redirect.`);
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
                                value={form.password_confirm}
                                onChange={(e) => setForm({ ...form, password_confirm: e.target.value })}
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

                {/* Social Login Buttons */}
                <div className="space-y-3 pt-2 border-t border-slate-800">
                    <p className="text-[11px] text-center text-slate-500 uppercase tracking-wider">
                        Or continue with Socialite OAuth
                    </p>
                    <div className="grid grid-cols-2 gap-2.5">
                        {[
                            { id: 'google', label: 'Google' },
                            { id: 'github', label: 'GitHub' },
                            { id: 'facebook', label: 'Facebook' },
                            { id: 'linkedin-openid', label: 'LinkedIn' },
                        ].map((p) => (
                            <button
                                key={p.id}
                                type="button"
                                onClick={() => handleSocialLogin(p.id)}
                                className="py-2 px-3 rounded-xl bg-slate-950 border border-slate-800 hover:border-slate-700 text-xs font-medium text-slate-300 transition"
                            >
                                {p.label}
                            </button>
                        ))}
                    </div>
                </div>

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