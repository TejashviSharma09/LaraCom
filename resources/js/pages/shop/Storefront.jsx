import React, { useState, useEffect } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import axios from 'axios';
import { useAuth } from '../../context/AuthContext';
import {
    ShoppingBag,
    ShoppingCart,
    Search,
    ShieldCheck,
    Plus,
    Minus,
    Trash2,
    ArrowRight,
    User,
    LogOut,
    LayoutDashboard,
    X,
} from 'lucide-react';

const FALLBACK_PRODUCTS = [
    {
        id: 1,
        title: 'Pro Wireless Mechanical Keyboard',
        description: 'Hot-swappable RGB tactile switches with aircraft-grade aluminum frame.',
        price: 149.99,
        image: 'https://images.unsplash.com/photo-1595225476474-87563907a212?auto=format&fit=crop&w=600&q=80',
    },
    {
        id: 2,
        title: 'Studio Active Noise-Canceling Headphones',
        description: '40-hour battery life, lossless USB-C audio, and spatial head tracking.',
        price: 279.00,
        image: 'https://images.unsplash.com/photo-1505740420928-5e560c06d30e?auto=format&fit=crop&w=600&q=80',
    },
    {
        id: 3,
        title: 'UltraWide 34" Curved Creator Monitor',
        description: 'WQHD IPS panel with 99% DCI-P3 color accuracy and 90W Thunderbolt hub.',
        price: 649.50,
        image: 'https://images.unsplash.com/photo-1527443224154-c4a3942d3acf?auto=format&fit=crop&w=600&q=80',
    },
    {
        id: 4,
        title: 'Ergonomic Precision Vertical Mouse',
        description: '8000 DPI optical sensor engineered to eliminate wrist pronation.',
        price: 89.00,
        image: 'https://images.unsplash.com/photo-1527864550417-7fd91fc51a46?auto=format&fit=crop&w=600&q=80',
    },
];

export default function Storefront() {
    const {
        user,
        logout,
        hasRole,
        cart,
        addToCart,
        updateCartQty,
        removeFromCart,
        cartTotal,
    } = useAuth();

    const navigate = useNavigate();
    const [products, setProducts] = useState([]);
    const [search, setSearch] = useState('');
    const [loading, setLoading] = useState(true);
    const [cartOpen, setCartOpen] = useState(false);

    useEffect(() => {
        axios
            .get('/api/v1/products')
            .then((res) => {
                const list = res.data?.data || res.data;
                setProducts(Array.isArray(list) && list.length ? list : FALLBACK_PRODUCTS);
            })
            .catch(() => {
                setProducts(FALLBACK_PRODUCTS);
            })
            .finally(() => setLoading(false));
    }, []);

    const filteredProducts = products.filter(
        (p) =>
            p.title?.toLowerCase().includes(search.toLowerCase()) ||
            p.description?.toLowerCase().includes(search.toLowerCase())
    );

    const cartCount = cart.reduce((acc, item) => acc + item.quantity, 0);

    return (
        <div className="min-h-screen bg-slate-950 text-slate-100 flex flex-col">
            {/* Top Navigation */}
            <header className="sticky top-0 z-30 bg-slate-950/80 backdrop-blur-md border-b border-slate-800">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
                    <Link to="/" className="flex items-center gap-2.5 font-bold text-lg tracking-tight">
                        <div className="w-9 h-9 rounded-xl bg-indigo-600 flex items-center justify-center text-white">
                            <ShoppingBag className="w-5 h-5" />
                        </div>
                        <span>NovaStore</span>
                    </Link>

                    {/* Search Bar */}
                    <div className="flex-1 max-w-md relative hidden sm:block">
                        <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                        <input
                            type="text"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search products..."
                            className="w-full bg-slate-900 border border-slate-800 rounded-xl pl-10 pr-4 py-2 text-sm text-slate-100 placeholder-slate-500 focus:outline-none focus:border-indigo-500"
                        />
                    </div>

                    {/* Right Actions */}
                    <div className="flex items-center gap-3">
                        {hasRole(['Admin', 'Editor', 'Shop Manager']) && (
                            <Link
                                to="/admin"
                                className="flex items-center gap-2 px-3.5 py-2 rounded-xl bg-indigo-500/10 border border-indigo-500/30 text-indigo-400 hover:bg-indigo-500/20 text-xs font-semibold transition"
                            >
                                <LayoutDashboard className="w-4 h-4" />
                                <span>Admin Portal</span>
                            </Link>
                        )}

                        {user ? (
                            <div className="flex items-center gap-2">
                                <span className="text-xs text-slate-400 hidden md:inline">
                                    Hi, <strong className="text-slate-200">{user.first_name || user.name}</strong>
                                </span>
                                <button
                                    onClick={logout}
                                    title="Sign Out"
                                    className="p-2 rounded-xl bg-slate-900 border border-slate-800 text-slate-400 hover:text-rose-400 transition"
                                >
                                    <LogOut className="w-4 h-4" />
                                </button>
                            </div>
                        ) : (
                            <Link
                                to="/login"
                                className="flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-900 border border-slate-800 hover:border-slate-700 text-xs font-medium transition"
                            >
                                <User className="w-4 h-4 text-slate-400" />
                                <span>Sign In</span>
                            </Link>
                        )}

                        <button
                            onClick={() => setCartOpen(true)}
                            className="relative flex items-center gap-2 px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition"
                        >
                            <ShoppingCart className="w-4 h-4" />
                            <span>${cartTotal.toFixed(2)}</span>
                            {cartCount > 0 && (
                                <span className="px-1.5 py-0.5 text-[10px] bg-white text-indigo-950 font-bold rounded-full">
                                    {cartCount}
                                </span>
                            )}
                        </button>
                    </div>
                </div>
            </header>

            {/* Hero Banner */}
            <section className="relative overflow-hidden border-b border-slate-800 bg-gradient-to-b from-indigo-950/30 to-slate-950 py-14 px-4">
                <div className="max-w-7xl mx-auto flex flex-col md:flex-row items-center justify-between gap-8">
                    <div className="max-w-xl space-y-4">
                        <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-medium bg-indigo-500/10 text-indigo-400 border border-indigo-500/20">
                            <ShieldCheck className="w-3.5 h-3.5" /> Powered by Laravel API v1
                        </span>
                        <h1 className="text-3xl sm:text-5xl font-extrabold tracking-tight text-white">
                            Next-Gen Hardware for Builders & Creators.
                        </h1>
                        <p className="text-slate-400 text-sm sm:text-base">
                            Browse our live catalog synced directly with the `/api/v1/products` endpoint and checkout securely with Stripe, PayPal, or Razorpay.
                        </p>
                    </div>
                </div>
            </section>

            {/* Product Grid */}
            <main className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 flex-1 w-full">
                {loading ? (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        {[1, 2, 3, 4].map((n) => (
                            <div key={n} className="h-80 rounded-2xl bg-slate-900 animate-pulse border border-slate-800" />
                        ))}
                    </div>
                ) : (
                    <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                        {filteredProducts.map((product) => (
                            <div
                                key={product.id}
                                className="group bg-slate-900 border border-slate-800 hover:border-indigo-500/50 rounded-2xl overflow-hidden flex flex-col transition"
                            >
                                <div className="aspect-[4/3] bg-slate-800 overflow-hidden relative">
                                    <img
                                        src={product.image}
                                        alt={product.title}
                                        className="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                                    />
                                </div>
                                <div className="p-5 flex-1 flex flex-col justify-between space-y-4">
                                    <div>
                                        <h3 className="font-semibold text-base text-white line-clamp-1">
                                            {product.title}
                                        </h3>
                                        <p className="text-xs text-slate-400 mt-1 line-clamp-2">
                                            {product.description}
                                        </p>
                                    </div>
                                    <div className="flex items-center justify-between pt-2 border-t border-slate-800/80">
                                        <span className="text-lg font-bold text-white">
                                            ${Number(product.price).toFixed(2)}
                                        </span>
                                        <button
                                            onClick={() => addToCart(product, 1)}
                                            className="flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold transition"
                                        >
                                            <Plus className="w-3.5 h-3.5" /> Add to Cart
                                        </button>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </main>

            {/* Slide-Over Cart Drawer */}
            {cartOpen && (
                <div className="fixed inset-0 z-50 flex justify-end bg-black/60 backdrop-blur-sm">
                    <div className="w-full max-w-md bg-slate-900 border-l border-slate-800 h-full flex flex-col justify-between p-6">
                        <div className="flex items-center justify-between pb-4 border-b border-slate-800">
                            <h2 className="text-lg font-bold flex items-center gap-2">
                                <ShoppingCart className="w-5 h-5 text-indigo-400" /> Your Cart ({cartCount})
                            </h2>
                            <button
                                onClick={() => setCartOpen(false)}
                                className="p-1.5 rounded-lg text-slate-400 hover:text-white bg-slate-800"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>

                        <div className="flex-1 overflow-y-auto py-4 space-y-4">
                            {cart.length === 0 ? (
                                <p className="text-center text-slate-500 text-sm py-12">Your cart is empty.</p>
                            ) : (
                                cart.map((item) => (
                                    <div
                                        key={item.id}
                                        className="flex items-center gap-3 bg-slate-950/60 border border-slate-800 p-3 rounded-xl"
                                    >
                                        <img
                                            src={item.image}
                                            alt={item.title}
                                            className="w-14 h-14 rounded-lg object-cover bg-slate-800"
                                        />
                                        <div className="flex-1 min-w-0">
                                            <h4 className="text-sm font-medium text-white truncate">{item.title}</h4>
                                            <p className="text-xs text-indigo-400 font-semibold">
                                                ${Number(item.price).toFixed(2)}
                                            </p>
                                            <div className="flex items-center gap-2 mt-2">
                                                <button
                                                    onClick={() => updateCartQty(item.id, item.quantity - 1)}
                                                    className="p-1 rounded bg-slate-800 hover:bg-slate-700"
                                                >
                                                    <Minus className="w-3 h-3" />
                                                </button>
                                                <span className="text-xs font-semibold w-5 text-center">
                                                    {item.quantity}
                                                </span>
                                                <button
                                                    onClick={() => updateCartQty(item.id, item.quantity + 1)}
                                                    className="p-1 rounded bg-slate-800 hover:bg-slate-700"
                                                >
                                                    <Plus className="w-3 h-3" />
                                                </button>
                                            </div>
                                        </div>
                                        <button
                                            onClick={() => removeFromCart(item.id)}
                                            className="p-2 text-slate-500 hover:text-rose-400"
                                        >
                                            <Trash2 className="w-4 h-4" />
                                        </button>
                                    </div>
                                ))
                            )}
                        </div>

                        {cart.length > 0 && (
                            <div className="pt-4 border-t border-slate-800 space-y-4">
                                <div className="flex justify-between text-base font-bold">
                                    <span>Subtotal</span>
                                    <span>${cartTotal.toFixed(2)}</span>
                                </div>
                                <button
                                    onClick={() => {
                                        setCartOpen(false);
                                        navigate('/checkout');
                                    }}
                                    className="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white font-semibold text-sm flex items-center justify-center gap-2 transition"
                                >
                                    <span>Proceed to Checkout</span>
                                    <ArrowRight className="w-4 h-4" />
                                </button>
                            </div>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}