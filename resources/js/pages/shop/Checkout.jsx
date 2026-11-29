import React, { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import axios from 'axios';
import { PayPalScriptProvider, PayPalButtons } from '@paypal/react-paypal-js';
import { loadStripe } from '@stripe/stripe-js';
import { Elements, CardElement, useStripe, useElements } from '@stripe/react-stripe-js';
import { useAuth } from '../../context/AuthContext';
import {
    CreditCard,
    CheckCircle2,
    ArrowLeft,
    Lock,
    Loader2,
    Wallet,
    Smartphone,
} from 'lucide-react';

// Initialize Stripe outside of component render
const stripePromise = loadStripe(import.meta.env.VITE_STRIPE_KEY || 'pk_test_placeholder');

// Helper to load Razorpay's official checkout.js script on demand
const loadRazorpayScript = () =>
    new Promise((resolve) => {
        if (window.Razorpay) return resolve(true);
        const script = document.createElement('script');
        script.src = 'https://checkout.razorpay.com/v1/checkout.js';
        script.onload = () => resolve(true);
        script.onerror = () => resolve(false);
        document.body.appendChild(script);
    });

function CheckoutForm() {
    const stripe = useStripe();
    const elements = useElements();
    const { cart, cartTotal, clearCart, user } = useAuth();
    const navigate = useNavigate();

    const [gateway, setGateway] = useState('stripe');
    const [processing, setProcessing] = useState(false);
    const [orderComplete, setOrderComplete] = useState(null);
    const [error, setError] = useState('');

    const [shipping, setShipping] = useState({
        first_name: user?.first_name || '',
        last_name: user?.last_name || '',
        email: user?.email || '',
        address: '',
    });

    const isShippingValid =
        shipping.first_name.trim() !== '' &&
        shipping.last_name.trim() !== '' &&
        shipping.email.trim() !== '' &&
        shipping.address.trim() !== '';

    // Format cart items as required by PaymentController validation:
    // 'items' => 'required|array|min:1', 'items.*.product_id' => 'required|exists:products,id'
    const formattedItems = cart.map((item) => ({
        product_id: item.id,
        title: item.title,
        price: item.price,
        quantity: item.quantity,
    }));

    const recordOrderInDatabase = async () => {
        await axios.post('/api/v1/orders', {
            first_name: shipping.first_name,
            last_name: shipping.last_name,
            email: shipping.email,
            items: formattedItems,
        });
    };

    // shouldRecordOrder = true for Stripe (since Stripe intent doesn't save the order on backend)
    // shouldRecordOrder = false if PaymentController already calls $this->recordOrder() in verify/capture
    const finalizeSuccess = async (reference, gatewayLabel, shouldRecordOrder = true) => {
        if (shouldRecordOrder) {
            await recordOrderInDatabase();
        }
        setOrderComplete({
            reference,
            gateway: gatewayLabel,
            total: cartTotal,
        });
        clearCart();
    };

    const handlePayment = async (e) => {
        e.preventDefault();
        if (gateway === 'paypal') return; // Handled by PayPalButtons component

        setProcessing(true);
        setError('');

        try {
            // ==========================================
            // 1. STRIPE FLOW
            // ==========================================
            if (gateway === 'stripe') {
                if (!stripe || !elements) {
                    throw new Error('Stripe has not initialized yet.');
                }

                const { data } = await axios.post('/api/v1/payments/stripe/intent', {
                    amount: cartTotal,
                    currency: 'usd',
                    items: formattedItems, // Included in case Stripe also validates items
                });

                const cardElement = elements.getElement(CardElement);
                const result = await stripe.confirmCardPayment(data.clientSecret, {
                    payment_method: {
                        card: cardElement,
                        billing_details: {
                            name: `${shipping.first_name} ${shipping.last_name}`.trim(),
                            email: shipping.email,
                        },
                    },
                });

                if (result.error) {
                    throw new Error(result.error.message);
                }

                if (result.paymentIntent?.status !== 'succeeded') {
                    throw new Error(`Unexpected payment status: ${result.paymentIntent?.status}`);
                }

                await finalizeSuccess(result.paymentIntent.id, 'STRIPE', true);
            }

            // ==========================================
            // 2. RAZORPAY FLOW (Order -> Modal -> Verify)
            // ==========================================
            else if (gateway === 'razorpay') {
                const sdkLoaded = await loadRazorpayScript();
                if (!sdkLoaded) {
                    throw new Error('Failed to load Razorpay SDK. Check your internet connection.');
                }

                // Step A: Pass `items` (and `amount`/`currency`) to Razorpay Order endpoint
                const { data } = await axios.post('/api/v1/payments/razorpay/order', {
                    items: formattedItems,
                    amount: cartTotal,
                    // currency: 'INR',
                    currency: 'USD',
                });

                // Step B: Configure & Open Razorpay Modal
                const options = {
                    key: data.key || import.meta.env.VITE_RAZORPAY_KEY,
                    amount: data.amount,
                    // currency: data.currency || 'INR',
                    currency: data.currency || 'USD',
                    name: 'NovaStore',
                    description: 'Storefront Order Checkout',
                    order_id: data.order_id,
                    prefill: {
                        name: `${shipping.first_name} ${shipping.last_name}`.trim(),
                        email: shipping.email,
                    },
                    theme: { color: '#4f46e5' },
                    handler: async function (response) {
                        try {
                            setProcessing(true);
                            // Step C: Verify Signature & Save Order on Backend
                            const verifyRes = await axios.post('/api/v1/payments/razorpay/verify', {
                                razorpay_order_id: response.razorpay_order_id,
                                razorpay_payment_id: response.razorpay_payment_id,
                                razorpay_signature: response.razorpay_signature,
                                shipping,
                                items: formattedItems,
                            });

                            // If verifyRazorpaySignature already saved the order, skip duplicate POST /api/v1/orders
                            const alreadySavedOnBackend = Boolean(verifyRes.data?.order_id);
                            await finalizeSuccess(
                                verifyRes.data?.reference || response.razorpay_payment_id,
                                'RAZORPAY',
                                !alreadySavedOnBackend
                            );
                        } catch (verifyErr) {
                            setError(
                                verifyErr.response?.data?.message ||
                                    'Razorpay signature verification failed.'
                            );
                        } finally {
                            setProcessing(false);
                        }
                    },
                    modal: {
                        ondismiss: function () {
                            setProcessing(false);
                        },
                    },
                };

                const rzp = new window.Razorpay(options);
                rzp.on('payment.failed', function (resp) {
                    setError(resp.error?.description || 'Razorpay payment failed.');
                    setProcessing(false);
                });
                rzp.open();
                return;
            }
        } catch (err) {
            setError(err.response?.data?.message || err.message || 'Payment failed.');
            setProcessing(false);
        }
    };

    if (orderComplete) {
        return (
            <div className="min-h-screen bg-slate-950 text-slate-100 flex items-center justify-center p-6">
                <div className="max-w-md w-full bg-slate-900 border border-slate-800 rounded-2xl p-8 text-center space-y-5">
                    <div className="w-16 h-16 bg-emerald-500/10 text-emerald-400 rounded-full flex items-center justify-center mx-auto">
                        <CheckCircle2 className="w-9 h-9" />
                    </div>
                    <h2 className="text-2xl font-bold">Payment Succeeded!</h2>
                    <p className="text-sm text-slate-400">
                        Your payment of <strong className="text-white">${orderComplete.total.toFixed(2)}</strong> via{' '}
                        <strong className="text-indigo-400">{orderComplete.gateway}</strong> is complete.
                    </p>
                    <div className="bg-slate-950 border border-slate-800 rounded-xl p-3 text-xs font-mono text-slate-400">
                        Reference ID: {orderComplete.reference}
                    </div>
                    <button
                        onClick={() => navigate('/')}
                        className="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-sm transition"
                    >
                        Continue Shopping
                    </button>
                </div>
            </div>
        );
    }

    return (
        <div className="min-h-screen bg-slate-950 text-slate-100 py-10 px-4">
            <div className="max-w-5xl mx-auto space-y-8">
                <Link
                    to="/"
                    className="inline-flex items-center gap-2 text-sm text-slate-400 hover:text-white transition"
                >
                    <ArrowLeft className="w-4 h-4" /> Back to Storefront
                </Link>

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-8">
                    <form onSubmit={handlePayment} className="lg:col-span-2 space-y-6">
                        <div className="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-4">
                            <h2 className="text-lg font-bold">1. Shipping Details</h2>
                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <input
                                    required
                                    placeholder="First Name"
                                    value={shipping.first_name}
                                    onChange={(e) => setShipping({ ...shipping, first_name: e.target.value })}
                                    className="bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm"
                                />
                                <input
                                    required
                                    placeholder="Last Name"
                                    value={shipping.last_name}
                                    onChange={(e) => setShipping({ ...shipping, last_name: e.target.value })}
                                    className="bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm"
                                />
                            </div>
                            <input
                                required
                                type="email"
                                placeholder="Email Address"
                                value={shipping.email}
                                onChange={(e) => setShipping({ ...shipping, email: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm"
                            />
                            <input
                                required
                                placeholder="Street Address"
                                value={shipping.address}
                                onChange={(e) => setShipping({ ...shipping, address: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm"
                            />
                        </div>

                        <div className="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-4">
                            <h2 className="text-lg font-bold">2. Select Payment Gateway</h2>
                            <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                                {[
                                    { id: 'stripe', label: 'Stripe Card', icon: CreditCard, desc: 'USD / Global Cards' },
                                    { id: 'paypal', label: 'PayPal', icon: Wallet, desc: 'PayPal Express' },
                                    { id: 'razorpay', label: 'Razorpay', icon: Smartphone, desc: 'UPI / Cards / NetBanking' },
                                ].map((g) => {
                                    const Icon = g.icon;
                                    const active = gateway === g.id;
                                    return (
                                        <button
                                            type="button"
                                            key={g.id}
                                            onClick={() => {
                                                setError('');
                                                setGateway(g.id);
                                            }}
                                            className={`p-4 rounded-xl border text-left transition flex flex-col justify-between gap-2 ${
                                                active
                                                    ? 'bg-indigo-600/10 border-indigo-500 text-white'
                                                    : 'bg-slate-950 border-slate-800 text-slate-400 hover:border-slate-700'
                                            }`}
                                        >
                                            <Icon className={`w-5 h-5 ${active ? 'text-indigo-400' : 'text-slate-500'}`} />
                                            <div>
                                                <div className="text-sm font-semibold">{g.label}</div>
                                                <div className="text-[11px] text-slate-500">{g.desc}</div>
                                            </div>
                                        </button>
                                    );
                                })}
                            </div>

                            {/* Stripe Card Element Input */}
                            {gateway === 'stripe' && (
                                <div className="p-4 rounded-xl bg-slate-950 border border-slate-800 space-y-2">
                                    <label className="text-xs text-slate-400 block">
                                        Card Details (Test card: 4242 4242 4242 4242)
                                    </label>
                                    <CardElement
                                        options={{
                                            style: {
                                                base: {
                                                    fontSize: '14px',
                                                    color: '#f1f5f9',
                                                    '::placeholder': { color: '#64748b' },
                                                },
                                                invalid: { color: '#fb7185' },
                                            },
                                        }}
                                    />
                                </div>
                            )}

                            {error && (
                                <div className="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs text-rose-300">
                                    {error}
                                </div>
                            )}

                            {/* Submit Button for Stripe & Razorpay */}
                            {gateway !== 'paypal' && (
                                <button
                                    type="submit"
                                    disabled={processing || cart.length === 0}
                                    className="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 text-white font-semibold text-sm flex items-center justify-center gap-2 transition"
                                >
                                    {processing ? (
                                        <>
                                            <Loader2 className="w-4 h-4 animate-spin" /> Confirming Payment...
                                        </>
                                    ) : (
                                        <>
                                            <Lock className="w-4 h-4" /> Pay ${cartTotal.toFixed(2)} via {gateway.toUpperCase()}
                                        </>
                                    )}
                                </button>
                            )}

                            {/* Official PayPal Smart Buttons Flow */}
                            {gateway === 'paypal' && (
                                <div className="pt-2 space-y-2">
                                    {!isShippingValid && (
                                        <p className="text-xs text-amber-400">
                                            Please complete all shipping fields above to enable PayPal checkout.
                                        </p>
                                    )}
                                    <PayPalScriptProvider
                                        options={{
                                            'client-id': import.meta.env.VITE_PAYPAL_CLIENT_ID || 'test',
                                            currency: 'USD',
                                        }}
                                    >
                                        <PayPalButtons
                                            style={{ layout: 'vertical', shape: 'rect' }}
                                            disabled={!isShippingValid || cart.length === 0 || processing}
                                            createOrder={async () => {
                                                setError('');
                                                const res = await axios.post('/api/v1/payments/paypal/create', {
                                                    items: formattedItems,
                                                    amount: cartTotal,
                                                    currency: 'USD',
                                                });
                                                if (!res.data?.id) {
                                                    throw new Error('Could not create PayPal order ID.');
                                                }
                                                return res.data.id;
                                            }}
                                            onApprove={async (data) => {
                                                try {
                                                    setProcessing(true);
                                                    const res = await axios.post('/api/v1/payments/paypal/capture', {
                                                        order_id: data.orderID,
                                                        shipping,
                                                        items: formattedItems,
                                                    });

                                                    const status = res.data?.status;
                                                    if (status && status !== 'COMPLETED') {
                                                        throw new Error(`PayPal capture status: ${status}`);
                                                    }

                                                    const alreadySavedOnBackend = Boolean(res.data?.order_id);
                                                    await finalizeSuccess(
                                                        res.data?.reference || res.data?.id || data.orderID,
                                                        'PAYPAL',
                                                        !alreadySavedOnBackend
                                                    );
                                                } catch (captureErr) {
                                                    setError(
                                                        captureErr.response?.data?.message ||
                                                            captureErr.message ||
                                                            'Failed to capture PayPal payment.'
                                                    );
                                                } finally {
                                                    setProcessing(false);
                                                }
                                            }}
                                            onError={(err) => {
                                                console.error('PayPal Error:', err);
                                                setError('PayPal checkout could not be completed.');
                                            }}
                                        />
                                    </PayPalScriptProvider>
                                </div>
                            )}
                        </div>
                    </form>

                    {/* Order Summary */}
                    <div className="bg-slate-900 border border-slate-800 rounded-2xl p-6 h-fit space-y-4">
                        <h3 className="text-base font-bold">Order Summary</h3>
                        <div className="space-y-3 divide-y divide-slate-800">
                            {cart.map((item) => (
                                <div key={item.id} className="pt-3 first:pt-0 flex justify-between text-sm">
                                    <span className="text-slate-300">
                                        {item.title} <strong className="text-slate-500">x{item.quantity}</strong>
                                    </span>
                                    <span className="font-medium">${(item.price * item.quantity).toFixed(2)}</span>
                                </div>
                            ))}
                        </div>
                        <div className="pt-4 border-t border-slate-800 flex justify-between text-base font-bold">
                            <span>Total Due</span>
                            <span className="text-indigo-400">${cartTotal.toFixed(2)}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    );
}

export default function Checkout() {
    return (
        <Elements stripe={stripePromise}>
            <CheckoutForm />
        </Elements>
    );
}