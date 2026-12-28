import React, { useState } from 'react';
import { Link, Navigate } from 'react-router-dom';
import axios from 'axios';
import { useAuth } from '../../context/AuthContext';

export default function VerifyEmail() {
    const { user, loading, fetchUser, logout } = useAuth();
    const [message, setMessage] = useState('');
    const [busy, setBusy] = useState(false);

    if (loading) return <p>Checking verification…</p>;
    if (!user) return <Navigate to="/login" replace />;

    const resend = async () => {
        setBusy(true);
        try {
            await axios.get('/sanctum/csrf-cookie');
            const { data } = await axios.post('/api/v1/email/verification-notification');
            setMessage(data.message);
        } catch (err) {
            setMessage(err.response?.data?.message || 'Unable to send verification email.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <main className="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-4">
            <section className="w-full max-w-md bg-slate-900 border border-slate-800 p-8 rounded-2xl space-y-4">
                <h1 className="text-2xl font-bold">{user.email_verified_at ? 'Email verified' : 'Verify your email'}</h1>
                {user.email_verified_at ? <Link to="/" className="text-indigo-400">Continue shopping</Link> : <>
                    <p className="text-sm text-slate-300">Open the verification link sent to {user.email} in this browser while signed in.</p>
                    <button disabled={busy} onClick={resend} className="w-full rounded-xl bg-indigo-600 py-3 disabled:opacity-50">Resend verification email</button>
                    <button onClick={fetchUser} className="w-full rounded-xl border border-slate-700 py-2">Check verification status</button>
                </>}
                {message && <p role="status" className="text-sm text-slate-300">{message}</p>}
                <button type="button" onClick={() => logout().catch(() => setMessage('Could not sign out. Try again.'))} className="text-sm text-indigo-400">Sign out</button>
            </section>
        </main>
    );
}
