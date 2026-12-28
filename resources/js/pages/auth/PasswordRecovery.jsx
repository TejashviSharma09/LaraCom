import React, { useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import axios from 'axios';

export default function PasswordRecovery() {
    const { token } = useParams();
    const [params] = useSearchParams();
    const [email, setEmail] = useState(params.get('email') || '');
    const [password, setPassword] = useState('');
    const [confirmation, setConfirmation] = useState('');
    const [message, setMessage] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [done, setDone] = useState(false);

    const submit = async (event) => {
        event.preventDefault();
        setBusy(true);
        setError('');
        setMessage('');
        try {
            await axios.get('/sanctum/csrf-cookie');
            const { data } = await axios.post(token ? '/api/v1/reset-password' : '/api/v1/forgot-password',
                token ? { email, token, password, password_confirmation: confirmation } : { email });
            setMessage(data.message);
            setDone(Boolean(token));
            setPassword('');
            setConfirmation('');
        } catch (err) {
            setError(err.response?.data?.message || 'Request failed. Try again.');
        } finally {
            setBusy(false);
        }
    };

    const field = 'w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-3 text-sm';
    return (
        <main className="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-4">
            <section className="w-full max-w-md bg-slate-900 border border-slate-800 p-8 rounded-2xl space-y-5">
                <h1 className="text-2xl font-bold">{token ? 'Choose a new password' : 'Reset your password'}</h1>
                {message && <p role="status" className="text-emerald-300 text-sm">{message}</p>}
                {error && <p role="alert" className="text-rose-300 text-sm">{error}</p>}
                {!done && <form onSubmit={submit} className="space-y-3">
                    <label className="block text-sm">Email
                        <input className={field} required type="email" autoComplete="email" value={email} onChange={e => setEmail(e.target.value)} />
                    </label>
                    {token && <>
                        <label className="block text-sm">New password (at least 12 characters)
                            <input className={field} required minLength={12} type="password" autoComplete="new-password" value={password} onChange={e => setPassword(e.target.value)} />
                        </label>
                        <label className="block text-sm">Confirm password
                            <input className={field} required minLength={12} type="password" autoComplete="new-password" value={confirmation} onChange={e => setConfirmation(e.target.value)} />
                        </label>
                    </>}
                    <button disabled={busy} className="w-full py-3 rounded-xl bg-indigo-600 disabled:opacity-50 font-semibold">
                        {busy ? 'Please wait…' : token ? 'Reset password' : 'Send reset link'}
                    </button>
                </form>}
                <Link to="/login" className="text-sm text-indigo-400">Back to sign in</Link>
            </section>
        </main>
    );
}
