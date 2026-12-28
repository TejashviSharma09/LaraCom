import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import axios from 'axios';
import { useAuth } from '../../context/AuthContext';

const money = (minor, currency = 'USD') =>
    new Intl.NumberFormat('en-US', { style: 'currency', currency }).format(minor / 100);

export default function Checkout() {
    const { cart, user, clearCart } = useAuth();
    const location = useLocation();
    const items = useMemo(() => cart.map(item => ({ product_id: Number(item.id), quantity: Number(item.quantity) })), [cart]);
    const [quote, setQuote] = useState(null);
    const [shipping, setShipping] = useState({ first_name: '', last_name: '', shipping_address: '' });
    const [order, setOrder] = useState(null);
    const [busy, setBusy] = useState(false);
    const [quoting, setQuoting] = useState(false);
    const [error, setError] = useState('');
    const replay = useRef(null);

    useEffect(() => {
        if (user) setShipping(prev => ({
            ...prev,
            first_name: prev.first_name || user.first_name || '',
            last_name: prev.last_name || user.last_name || '',
        }));
    }, [user]);

    useEffect(() => {
        setQuote(null);
        if (!items.length) { setQuoting(false); return; }
        const controller = new AbortController();
        setQuoting(true);
        setError('');
        axios.post('/api/v1/checkout/quote', { items }, { signal: controller.signal })
            .then(({ data }) => setQuote(data.data))
            .catch(err => {
                if (!controller.signal.aborted) setError(err.response?.data?.message || 'Could not get the current cart price.');
            })
            .finally(() => { if (!controller.signal.aborted) setQuoting(false); });
        return () => controller.abort();
    }, [items]);

    const submit = async event => {
        event.preventDefault();
        if (!user?.email_verified_at || !quote || busy) return;
        const payload = { items, ...shipping };
        const fingerprint = JSON.stringify(payload);
        setBusy(true);
        setError('');
        try {
            // Reuse the same key when retrying an identical submission in this page.
            if (!replay.current || replay.current.fingerprint !== fingerprint) {
                replay.current = { fingerprint, key: crypto.randomUUID() };
            }
            await axios.get('/sanctum/csrf-cookie');
            const { data } = await axios.post('/api/v1/orders', { ...payload, checkout_key: replay.current.key });
            setOrder(data.data);
            clearCart();
        } catch (err) {
            setError(err.response?.data?.message || 'Could not save the unpaid order. You may retry.');
        } finally {
            setBusy(false);
        }
    };

    const field = 'w-full rounded-xl border border-slate-700 bg-slate-950 px-4 py-3';
    return (
        <main className="min-h-screen bg-slate-950 text-slate-100 p-5 md:p-10">
            <div className="mx-auto max-w-4xl space-y-6">
                <Link className="text-indigo-400 text-sm" to="/">← Storefront</Link>
                <h1 className="text-3xl font-bold">Checkout</h1>
                <div className="rounded-xl border border-amber-700/50 bg-amber-950/30 p-4 text-amber-200 text-sm">
                    Online payments are temporarily unavailable. You can save an unpaid order; no charge or fulfillment will occur.
                </div>
                {error && <p role="alert" className="text-rose-300">{error}</p>}
                {order ? (
                    <section className="rounded-2xl border border-slate-800 bg-slate-900 p-6 space-y-3">
                        <h2 className="text-xl font-bold">Unpaid order #{order.id} saved</h2>
                        <p>Status: Pending payment</p>
                        <p className="text-2xl font-semibold">{money(order.total_minor, order.currency)}</p>
                        <p className="text-slate-400 text-sm">No money has been collected.</p>
                        <Link to="/account" className="text-indigo-400">View your orders</Link>
                    </section>
                ) : !items.length ? <p>Your cart is empty.</p> : (
                    <div className="grid md:grid-cols-2 gap-5">
                        <section className="rounded-2xl border border-slate-800 bg-slate-900 p-6 space-y-4">
                            <h2 className="text-lg font-semibold">Current price from the server</h2>
                            {quoting && <p className="text-slate-400">Loading current prices…</p>}
                            {quote?.items.map(line => (
                                <div key={line.product_id} className="flex justify-between gap-3 text-sm border-b border-slate-800 pb-3">
                                    <span>{line.title} × {line.quantity}</span>
                                    <span>{money(line.total_minor, quote.currency)}</span>
                                </div>
                            ))}
                            {quote && <div className="flex justify-between text-lg font-semibold">
                                <span>Total</span><span>{money(quote.total_minor, quote.currency)}</span>
                            </div>}
                            <p className="text-xs text-slate-400">Prices are recalculated before the unpaid order is saved.</p>
                        </section>
                        <section className="rounded-2xl border border-slate-800 bg-slate-900 p-6 space-y-4">
                            <h2 className="text-lg font-semibold">Shipping information</h2>
                            {!user ? <Link to="/login" state={{ from: location }} className="text-indigo-400">Sign in to save an unpaid order</Link>
                                : !user.email_verified_at ? <Link to="/verify-email" className="text-indigo-400">Verify your email to continue</Link>
                                : <form onSubmit={submit} className="space-y-3">
                                    <label className="block text-sm">First name<input required maxLength={100} className={field} value={shipping.first_name} onChange={e => setShipping({ ...shipping, first_name: e.target.value })} /></label>
                                    <label className="block text-sm">Last name<input required maxLength={100} className={field} value={shipping.last_name} onChange={e => setShipping({ ...shipping, last_name: e.target.value })} /></label>
                                    <label className="block text-sm">Shipping address<textarea required maxLength={500} className={field} value={shipping.shipping_address} onChange={e => setShipping({ ...shipping, shipping_address: e.target.value })} /></label>
                                    <p className="text-sm text-slate-400">{user.email}</p>
                                    <button disabled={busy || quoting || !quote} className="w-full rounded-xl bg-indigo-600 py-3 font-semibold disabled:opacity-50">
                                        {busy ? 'Saving…' : 'Save unpaid order'}
                                    </button>
                                </form>}
                        </section>
                    </div>
                )}
            </div>
        </main>
    );
}
