import React, { useEffect, useState } from 'react';
import { Link, Navigate, useLocation, useSearchParams } from 'react-router-dom';
import axios from 'axios';
import { useAuth } from '../../context/AuthContext';

const providers = [
    ['google', 'Google'], ['github', 'GitHub'], ['facebook', 'Facebook'], ['linkedin-openid', 'LinkedIn'],
];
const field = 'w-full rounded-xl bg-slate-950 border border-slate-700 px-4 py-3 text-sm';

export default function Account() {
    const { user, loading, fetchUser, logout } = useAuth();
    const location = useLocation();
    const [params] = useSearchParams();
    const [accounts, setAccounts] = useState([]);
    const [orders, setOrders] = useState([]);
    const [ordersPage, setOrdersPage] = useState(1);
    const [ordersLastPage, setOrdersLastPage] = useState(1);
    const [currentPassword, setCurrentPassword] = useState('');
    const [profile, setProfile] = useState({ first_name: '', last_name: '', email: '' });
    const [password, setPassword] = useState({ current_password: '', password: '', password_confirmation: '' });
    const [message, setMessage] = useState(params.has('linked') ? 'Sign-in method linked.' : '');
    const [error, setError] = useState(params.has('error') ? 'Could not link this sign-in method.' : '');
    const [busy, setBusy] = useState(false);

    const loadOrders = async page => {
        const { data } = await axios.get('/api/v1/user/orders', { params: { page } });
        setOrders(data.data);
        setOrdersPage(data.meta?.current_page || 1);
        setOrdersLastPage(data.meta?.last_page || 1);
    };

    useEffect(() => {
        if (!user?.email_verified_at) return;
        setProfile({ first_name: user.first_name, last_name: user.last_name, email: user.email });
        axios.get('/api/v1/user/social-accounts').then(({ data }) => setAccounts(data.data))
            .catch(() => setError('Could not load linked accounts.'));
        loadOrders(1).catch(() => setError('Could not load orders.'));
    }, [user?.id, user?.email_verified_at, user?.email]);

    if (loading) return <p>Loading account…</p>;
    if (!user) return <Navigate to="/login" state={{ from: location }} replace />;
    if (!user.email_verified_at) return <Navigate to="/verify-email" replace />;

    const execute = async action => {
        setBusy(true);
        setError('');
        setMessage('');
        try {
            await axios.get('/sanctum/csrf-cookie');
            await action();
        } catch (err) {
            setError(err.response?.data?.message || 'Request failed.');
        } finally {
            setBusy(false);
            setCurrentPassword('');
        }
    };

    const link = provider => execute(async () => {
        const { data } = await axios.post('/api/v1/user/social-accounts/' + provider + '/link', { current_password: currentPassword });
        window.location.assign(data.redirect_url);
    });
    const unlink = id => execute(async () => {
        await axios.delete('/api/v1/user/social-accounts/' + id, { data: { current_password: currentPassword } });
        setAccounts(prev => prev.filter(account => account.id !== id));
        setMessage('Sign-in method removed.');
    });
    const saveProfile = event => {
        event.preventDefault();
        execute(async () => {
            const { data } = await axios.put('/api/v1/user/info', { ...profile, current_password: currentPassword });
            if (data.reauthenticate) window.location.assign('/login');
            else { await fetchUser(); setMessage('Profile saved.'); }
        });
    };
    const savePassword = event => {
        event.preventDefault();
        execute(async () => {
            await axios.put('/api/v1/user/password', password);
            setPassword({ current_password: '', password: '', password_confirmation: '' });
            await fetchUser();
            window.location.assign('/login');
        });
    };

    return (
        <main className="min-h-screen bg-slate-950 text-slate-100 p-5 md:p-10">
            <div className="mx-auto max-w-4xl space-y-6">
                <div className="flex justify-between items-center gap-4">
                    <Link to="/" className="text-indigo-400">← Storefront</Link>
                    {user.can_access_admin && <Link to="/admin" className="text-indigo-400">Admin portal</Link>}
                    <button className="text-sm text-rose-300" onClick={() => logout().catch(() => setError('Could not sign out.'))}>Sign out</button>
                </div>
                <h1 className="text-3xl font-bold">My account</h1>
                {message && <p role="status" className="text-emerald-300">{message}</p>}
                {error && <p role="alert" className="text-rose-300">{error}</p>}
                <div className="grid md:grid-cols-2 gap-5">
                    <form onSubmit={saveProfile} className="bg-slate-900 border border-slate-800 p-6 rounded-2xl space-y-3">
                        <h2 className="font-semibold text-lg">Profile</h2>
                        <input aria-label="First name" required className={field} value={profile.first_name} onChange={e => setProfile({ ...profile, first_name: e.target.value })} />
                        <input aria-label="Last name" required className={field} value={profile.last_name} onChange={e => setProfile({ ...profile, last_name: e.target.value })} />
                        <input aria-label="Email" required type="email" className={field} value={profile.email} onChange={e => setProfile({ ...profile, email: e.target.value })} />
                        <input aria-label="Current password for email change" autoComplete="current-password" type="password" placeholder="Current password for email change" className={field} value={currentPassword} onChange={e => setCurrentPassword(e.target.value)} />
                        <button disabled={busy} className="rounded-xl bg-indigo-600 px-4 py-2">Save profile</button>
                    </form>
                    <form onSubmit={savePassword} className="bg-slate-900 border border-slate-800 p-6 rounded-2xl space-y-3">
                        <h2 className="font-semibold text-lg">Change password</h2>
                        {Object.entries(password).map(([name, value]) => <input key={name} aria-label={name.replaceAll('_', ' ')} placeholder={name.replaceAll('_', ' ')} required type="password" autoComplete={name === 'current_password' ? 'current-password' : 'new-password'} className={field} value={value} onChange={e => setPassword({ ...password, [name]: e.target.value })} />)}
                        <button disabled={busy} className="rounded-xl bg-indigo-600 px-4 py-2">Change password</button>
                        <Link to="/forgot-password" className="block text-sm text-indigo-400">Set a password or recover access</Link>
                    </form>
                </div>
                <section className="bg-slate-900 border border-slate-800 p-6 rounded-2xl space-y-4">
                    <h2 className="font-semibold text-lg">Linked sign-in methods</h2>
                    <p className="text-sm text-slate-400">{user.is_administrator ? 'Administrator accounts use local password authentication.' : 'Confirm your local password before linking or removing an account.'}</p>
                    <input aria-label="Current password" autoComplete="current-password" type="password" placeholder="Current password" className={field} value={currentPassword} onChange={e => setCurrentPassword(e.target.value)} />
                    {providers.map(([provider, label]) => {
                        const linked = accounts.find(a => a.provider === provider);
                        return <div key={provider} className="flex items-center justify-between border-t border-slate-800 pt-3">
                            <span>{label}</span>
                            <button disabled={busy || !currentPassword || (user.is_administrator && !linked)} className="rounded-xl border border-slate-700 px-4 py-2 disabled:opacity-50" onClick={() => linked ? unlink(linked.id) : link(provider)}>
                                {linked ? 'Unlink' : 'Link'}
                            </button>
                        </div>;
                    })}
                </section>
                <section className="bg-slate-900 border border-slate-800 p-6 rounded-2xl space-y-4">
                    <h2 className="font-semibold text-lg">Orders</h2>
                    {!orders.length && <p className="text-slate-400 text-sm">No orders on this account.</p>}
                    {orders.map(order => <div key={order.id} className="flex justify-between gap-4 border-t border-slate-800 pt-3">
                        <span>#{order.id} · {order.status.replaceAll('_', ' ')}</span>
                        <span>{order.total_minor !== null ? (order.total_minor / 100).toFixed(2) + ' ' + order.currency : 'Unverified'}</span>
                    </div>)}
                    <div className="flex gap-4 text-sm">
                        <button disabled={ordersPage <= 1} onClick={() => loadOrders(ordersPage - 1).catch(() => setError('Could not load orders.'))}>Previous</button>
                        <span>Page {ordersPage} of {ordersLastPage}</span>
                        <button disabled={ordersPage >= ordersLastPage} onClick={() => loadOrders(ordersPage + 1).catch(() => setError('Could not load orders.'))}>Next</button>
                    </div>
                </section>
            </div>
        </main>
    );
}
