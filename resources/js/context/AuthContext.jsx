import React, { createContext, useContext, useState, useEffect, useCallback } from 'react';
import axios from 'axios';

const AuthContext = createContext(null);

export const AuthProvider = ({ children }) => {
    const [user, setUser] = useState(null);
    const [loading, setLoading] = useState(true);
    const [cart, setCart] = useState(() => {
        try {
            const saved = localStorage.getItem('shop_cart');
            return saved ? JSON.parse(saved) : [];
        } catch {
            return [];
        }
    });

    // Save cart changes to localStorage
    useEffect(() => {
        localStorage.setItem('shop_cart', JSON.stringify(cart));
    }, [cart]);

    // Fetch current logged-in user via /api/v1/user
    const fetchUser = useCallback(async () => {
        try {
            const res = await axios.get('/api/v1/user');
            const profile = res.data.data ?? res.data;
            setUser(profile);
            return profile;
        } catch {
            setUser(null);
            return null;
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        fetchUser();
    }, [fetchUser]);

    // Login via /api/v1/login
    const login = async (email, password) => {
        await axios.get('/sanctum/csrf-cookie');
        await axios.post('/api/v1/login', { email, password });
        const profile = await fetchUser();
        if (!profile) throw new Error('Session could not be established.');
        return profile;
    };

    // Register via /api/v1/register
    const register = async (payload) => {
        await axios.get('/sanctum/csrf-cookie');
        const res = await axios.post('/api/v1/register', payload);
        return res.data;
    };

    // Logout via /api/v1/logout
    const logout = async () => {
        await axios.get('/sanctum/csrf-cookie');
        await axios.post('/api/v1/logout');
        setUser(null);
    };

    // RBAC Checkers (Supports Laravel UserResource with nested role & permissions)
    const hasRole = (roleNames = []) => {
        if (!user || !user.role) return false;
        const list = Array.isArray(roleNames) ? roleNames : [roleNames];
        return list.some(r => r.toLowerCase() === user.role.name?.toLowerCase());
    };

    const hasPermission = (permissionName) => {
        if (!user) return false;
        if (user.is_administrator) return true;
        const perms = user.permissions || user.role?.permissions || [];
        return perms.some(p => (typeof p === 'string' ? p === permissionName : p.name === permissionName));
    };

    // Cart Helpers
    const addToCart = (product, quantity = 1) => {
        setCart(prev => {
            const exists = prev.find(item => item.id === product.id);
            if (exists) {
                return prev.map(item =>
                    item.id === product.id ? { ...item, quantity: item.quantity + quantity } : item
                );
            }
            return [...prev, { ...product, quantity }];
        });
    };

    const updateCartQty = (productId, quantity) => {
        if (quantity <= 0) {
            removeFromCart(productId);
            return;
        }
        setCart(prev => prev.map(item => (item.id === productId ? { ...item, quantity } : item)));
    };

    const removeFromCart = (productId) => {
        setCart(prev => prev.filter(item => item.id !== productId));
    };

    const clearCart = () => setCart([]);

    const cartTotal = cart.reduce((sum, item) => sum + Number(item.price || 0) * item.quantity, 0);

    return (
        <AuthContext.Provider
            value={{
                user,
                setUser,
                loading,
                login,
                register,
                logout,
                fetchUser,
                hasRole,
                hasPermission,
                cart,
                addToCart,
                updateCartQty,
                removeFromCart,
                clearCart,
                cartTotal,
            }}
        >
            {children}
        </AuthContext.Provider>
    );
};

export const useAuth = () => {
    const context = useContext(AuthContext);
    if (!context) throw new Error('useAuth must be used within an AuthProvider');
    return context;
};