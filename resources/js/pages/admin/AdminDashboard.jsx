// resources/js/pages/admin/AdminDashboard.jsx
import React, { useState, useEffect, useCallback } from 'react';
import { Link } from 'react-router-dom';
import axios from 'axios';
import { useAuth } from '../../context/AuthContext';
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    BarElement,
    PointElement,
    LineElement,
    ArcElement,
    Title,
    Tooltip,
    Legend,
    Filler,
} from 'chart.js';
import { Bar, Line, Doughnut } from 'react-chartjs-2';
import {
    LayoutDashboard,
    Package,
    ShoppingCart,
    Users,
    Shield,
    UserCheck,
    LogOut,
    Plus,
    Trash2,
    Edit3,
    Download,
    Upload,
    Eye,
    Store,
    RefreshCw,
    CheckCircle2,
    AlertCircle,
    X,
} from 'lucide-react';

ChartJS.register(
    CategoryScale,
    LinearScale,
    BarElement,
    PointElement,
    LineElement,
    ArcElement,
    Title,
    Tooltip,
    Legend,
    Filler
);

export default function AdminDashboard() {
    const { user, logout, fetchUser, hasPermission } = useAuth();

    const [activeTab, setActiveTab] = useState(hasPermission('view_orders') ? 'dashboard' : 'products'); // dashboard | products | orders | users | roles | profile
    const [chartType, setChartType] = useState('bar'); // bar | line
    const [loading, setLoading] = useState(false);
    const [toast, setToast] = useState(null);

    // Resource states
    const [chartData, setChartData] = useState([]);
    const [products, setProducts] = useState([]);
    const [orders, setOrders] = useState([]);
    const [users, setUsers] = useState([]);
    const [roles, setRoles] = useState([]);
    const [permissions, setPermissions] = useState([]);

    // Modals & Editing states
    const [productModal, setProductModal] = useState(null); // null or { id?, title, description, price, image }
    const [userModal, setUserModal] = useState(null);       // null or { id?, first_name, last_name, email, role_id }
    const [roleModal, setRoleModal] = useState(null);       // null or { id?, name, permissions: [] }
    const [selectedOrder, setSelectedOrder] = useState(null);

    // Profile form states
    const [profileInfo, setProfileInfo] = useState({
        first_name: user?.first_name || '',
        last_name: user?.last_name || '',
        email: user?.email || '',
        current_password: '',
    });
    const [passwordForm, setPasswordForm] = useState({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const notify = (msg, type = 'success') => {
        setToast({ msg, type });
        setTimeout(() => setToast(null), 3500);
    };

    const loadAllData = useCallback(async () => {
        setLoading(true);
        try {
            const [chartRes, prodRes, ordRes, userRes, roleRes, permRes] = await Promise.allSettled([
                axios.get('/api/v1/chart'),
                axios.get(hasPermission('edit_products') ? '/api/v1/catalog/staff/products' : '/api/v1/products'),
                axios.get('/api/v1/orders'),
                axios.get('/api/v1/users'),
                axios.get('/api/v1/roles'),
                axios.get('/api/v1/permissions'),
            ]);

            if (chartRes.status === 'fulfilled') {
                const c = chartRes.value.data?.data || chartRes.value.data;
                setChartData(Array.isArray(c) ? c : []);
            } else {
                setChartData([]);
            }

            if (prodRes.status === 'fulfilled') {
                setProducts(prodRes.value.data?.data || prodRes.value.data || []);
            }
            if (ordRes.status === 'fulfilled') {
                setOrders(ordRes.value.data?.data || ordRes.value.data || []);
            }
            if (userRes.status === 'fulfilled') {
                setUsers(userRes.value.data?.data || userRes.value.data || []);
            }
            if (roleRes.status === 'fulfilled') {
                setRoles(roleRes.value.data?.data || roleRes.value.data || []);
            }
            if (permRes.status === 'fulfilled') {
                setPermissions(permRes.value.data?.data || permRes.value.data || []);
            }
        } finally {
            setLoading(false);
        }
    }, []);

    useEffect(() => {
        loadAllData();
    }, [loadAllData]);

    // --- 1. IMAGE UPLOAD (POST /api/v1/upload) ---
    const handleImageUpload = async (e) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const formData = new FormData();
        formData.append('image', file);

        try {
            const res = await axios.post('/api/v1/upload', formData, {
                headers: { 'Content-Type': 'multipart/form-data' },
            });
            setProductModal((prev) => ({ ...prev, image: res.data.url }));
            notify('Image uploaded successfully');
        } catch {
            notify('Image upload failed', 'error');
        }
    };

    // --- 2. PRODUCTS CRUD (/api/v1/products) ---
    const saveProduct = async (e) => {
        e.preventDefault();
        try {
            if (productModal.id) {
                await axios.put(`/api/v1/products/${productModal.id}`, productModal);
                notify('Product updated');
            } else {
                await axios.post('/api/v1/products', productModal);
                notify('Product created');
            }
            setProductModal(null);
            loadAllData();
        } catch (err) {
            notify(err.response?.data?.message || 'Error saving product', 'error');
        }
    };

    const deleteProduct = async (id) => {
        if (!window.confirm('Archive this product permanently?')) return;
        try {
            await axios.delete(`/api/v1/products/${id}`);
            loadAllData();
            notify('Product archived');
        } catch {
            notify('Failed to archive product', 'error');
        }
    };

    const publishProduct = async (id) => {
        try {
            await axios.patch(`/api/v1/catalog/products/${id}/status`, { status: 'published' });
            notify('Product published');
            loadAllData();
        } catch (err) {
            notify(err.response?.data?.message || 'Unable to publish product', 'error');
        }
    };

    // --- 3. ORDERS & CSV EXPORT (/api/v1/orders & /api/v1/orders/export-csv) ---
    const exportOrdersCsv = async () => {
        try {
            const res = await axios.get('/api/v1/orders/export-csv', { responseType: 'blob' });
            const url = window.URL.createObjectURL(new Blob([res.data]));
            const link = document.createElement('a');
            link.href = url;
            link.setAttribute('download', 'orders.csv');
            document.body.appendChild(link);
            link.click();
            link.remove();
            notify('Orders CSV downloaded');
        } catch {
            notify('Could not export CSV', 'error');
        }
    };

    const viewOrderDetails = async (id) => {
        try {
            const res = await axios.get(`/api/v1/orders/${id}`);
            setSelectedOrder(res.data?.data || res.data);
        } catch {
            setSelectedOrder(null);
            notify('Could not load order details', 'error');
        }
    };

    // --- 4. USERS CRUD (/api/v1/users) ---
    const saveUser = async (e) => {
        e.preventDefault();
        try {
            if (userModal.id) {
                await axios.put(`/api/v1/users/${userModal.id}`, userModal);
                notify('User updated');
            } else {
                await axios.post('/api/v1/users', userModal);
                notify('User created; verification email sent');
            }
            setUserModal(null);
            loadAllData();
        } catch (err) {
            notify(err.response?.data?.message || 'Failed to save user', 'error');
        }
    };

    const deleteUser = async (id) => {
        if (!window.confirm('Delete this user?')) return;
        try {
            await axios.delete(`/api/v1/users/${id}`);
            setUsers((prev) => prev.filter((u) => u.id !== id));
            notify('User removed');
        } catch {
            notify('Failed to delete user', 'error');
        }
    };

    // --- 5. ROLES CRUD (/api/v1/roles) ---
    const saveRole = async (e) => {
        e.preventDefault();
        try {
            if (roleModal.id) {
                await axios.put(`/api/v1/roles/${roleModal.id}`, roleModal);
                notify('Role updated');
            } else {
                await axios.post('/api/v1/roles', roleModal);
                notify('Role created');
            }
            setRoleModal(null);
            loadAllData();
        } catch {
            notify('Failed to save role', 'error');
        }
    };

    const deleteRole = async (id) => {
        if (!window.confirm('Delete this role?')) return;
        try {
            await axios.delete(`/api/v1/roles/${id}`);
            setRoles((prev) => prev.filter((r) => r.id !== id));
            notify('Role deleted');
        } catch {
            notify('Failed to delete role', 'error');
        }
    };

    // --- 6. PROFILE UPDATES (/api/v1/user/info & /api/v1/user/password) ---
    const handleUpdateInfo = async (e) => {
        e.preventDefault();
        try {
            const { data } = await axios.put('/api/v1/user/info', profileInfo);
            setProfileInfo(prev => ({ ...prev, current_password: '' }));
            await fetchUser();
            if (data.reauthenticate) { window.location.assign('/login'); return; }
            notify('Profile information updated');
        } catch {
            notify('Failed to update profile info', 'error');
        }
    };

    const handleUpdatePassword = async (e) => {
        e.preventDefault();
        try {
            await axios.put('/api/v1/user/password', passwordForm);
            setPasswordForm({ current_password: '', password: '', password_confirmation: '' });
            await fetchUser();
            window.location.assign('/login');
        } catch {
            notify('Failed to update password', 'error');
        }
    };

    // --- CHART.JS DATASETS ---
    const revenueChartData = {
        labels: chartData.map((d) => d.order_date),
        datasets: [
            {
                label: 'Daily Revenue ($)',
                data: chartData.map((d) => Number(d.order_gross_revenue)),
                backgroundColor: 'rgba(99, 102, 241, 0.5)',
                borderColor: 'rgb(99, 102, 241)',
                borderWidth: 2,
                fill: true,
                tension: 0.35,
                borderRadius: 6,
            },
        ],
    };

    const roleDistributionData = {
        labels: roles.map((r) => r.name),
        datasets: [
            {
                data: roles.map((r) => users.filter((u) => u.role?.id === r.id || u.role_id === r.id).length),
                backgroundColor: ['#6366f1', '#10b981', '#f59e0b', '#ec4899'],
                borderWidth: 0,
            },
        ],
    };

    return (
        <div className="min-h-screen bg-slate-950 text-slate-100 flex">
            {/* Sidebar */}
            <aside className="w-64 bg-slate-900 border-r border-slate-800 flex flex-col justify-between p-4 shrink-0">
                <div className="space-y-6">
                    <div className="flex items-center justify-between px-2">
                        <span className="font-bold text-lg tracking-tight text-white">Admin Portal</span>
                        <span className="text-[10px] px-2 py-0.5 rounded-full bg-indigo-500/20 text-indigo-400 font-semibold">
                            v1 API
                        </span>
                    </div>

                    <nav className="space-y-1">
                        {[
                            { id: 'dashboard', label: 'Analytics & Charts', icon: LayoutDashboard, allowed: hasPermission('view_orders') },
                            { id: 'products', label: 'Products', icon: Package, allowed: hasPermission('edit_products') },
                            { id: 'orders', label: 'Orders & CSV', icon: ShoppingCart, allowed: hasPermission('view_orders') },
                            { id: 'users', label: 'Users', icon: Users, allowed: user.is_administrator },
                            { id: 'roles', label: 'Roles & Permissions', icon: Shield, allowed: user.is_administrator },
                            { id: 'profile', label: 'My Profile', icon: UserCheck, allowed: true },
                        ].filter(item => item.allowed).map((item) => {
                            const Icon = item.icon;
                            const active = activeTab === item.id;
                            return (
                                <button
                                    key={item.id}
                                    onClick={() => setActiveTab(item.id)}
                                    className={`w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-sm font-medium transition ${
                                        active
                                            ? 'bg-indigo-600 text-white'
                                            : 'text-slate-400 hover:bg-slate-800/70 hover:text-slate-200'
                                    }`}
                                >
                                    <Icon className="w-4 h-4" />
                                    <span>{item.label}</span>
                                </button>
                            );
                        })}
                    </nav>
                </div>

                <div className="space-y-2 pt-4 border-t border-slate-800">
                    <Link
                        to="/"
                        className="w-full flex items-center gap-2.5 px-3.5 py-2 rounded-xl text-xs font-medium text-slate-300 hover:bg-slate-800 transition"
                    >
                        <Store className="w-4 h-4 text-indigo-400" />
                        <span>View Storefront</span>
                    </Link>
                    <button
                        onClick={() => logout().catch(() => notify('Could not sign out', 'error'))}
                        className="w-full flex items-center gap-2.5 px-3.5 py-2 rounded-xl text-xs font-medium text-rose-400 hover:bg-rose-500/10 transition"
                    >
                        <LogOut className="w-4 h-4" />
                        <span>Sign Out</span>
                    </button>
                </div>
            </aside>

            {/* Main Content */}
            <main className="flex-1 p-8 overflow-y-auto space-y-6">
                {/* Top Header */}
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold capitalize">{activeTab}</h1>
                        <p className="text-xs text-slate-400">
                            Signed in as <strong className="text-slate-200">{user?.first_name} {user?.last_name}</strong> ({user?.role?.name || 'Admin'})
                        </p>
                    </div>
                    <button
                        onClick={loadAllData}
                        className="flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-900 border border-slate-800 hover:border-slate-700 text-xs font-medium transition"
                    >
                        <RefreshCw className={`w-3.5 h-3.5 ${loading ? 'animate-spin text-indigo-400' : ''}`} />
                        <span>Refresh API</span>
                    </button>
                </div>

                {/* Toast Notification */}
                {toast && (
                    <div
                        className={`flex items-center gap-2 px-4 py-3 rounded-xl border text-xs font-medium ${
                            toast.type === 'error'
                                ? 'bg-rose-500/10 border-rose-500/30 text-rose-300'
                                : 'bg-emerald-500/10 border-emerald-500/30 text-emerald-300'
                        }`}
                    >
                        {toast.type === 'error' ? <AlertCircle className="w-4 h-4" /> : <CheckCircle2 className="w-4 h-4" />}
                        <span>{toast.msg}</span>
                    </div>
                )}

                {/* TAB 1: DASHBOARD & CHART.JS */}
                {activeTab === 'dashboard' && hasPermission('view_orders') && (
                    <div className="space-y-6">
                        <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
                            {[
                                { label: 'Loaded Products', val: products.length },
                                { label: 'Loaded Orders', val: orders.length },
                                { label: 'Loaded Users', val: users.length },
                                { label: 'Active Roles', val: roles.length },
                            ].map((stat, idx) => (
                                <div key={idx} className="bg-slate-900 border border-slate-800 p-5 rounded-2xl">
                                    <p className="text-xs text-slate-400">{stat.label}</p>
                                    <p className="text-2xl font-bold mt-1">{stat.val}</p>
                                </div>
                            ))}
                        </div>

                        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                            <div className="lg:col-span-2 bg-slate-900 border border-slate-800 p-6 rounded-2xl space-y-4">
                                <div className="flex items-center justify-between">
                                    <h3 className="font-bold text-sm">Verified paid revenue</h3>
                                    <div className="flex gap-2">
                                        {['bar', 'line'].map((t) => (
                                            <button
                                                key={t}
                                                onClick={() => setChartType(t)}
                                                className={`px-3 py-1 rounded-lg text-xs uppercase font-semibold ${
                                                    chartType === t
                                                        ? 'bg-indigo-600 text-white'
                                                        : 'bg-slate-800 text-slate-400'
                                                }`}
                                            >
                                                {t}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                                <div className="h-72">
                                    {!chartData.length ? <p className="text-sm text-slate-400">No verified paid revenue available.</p> : chartType === 'bar' ? (
                                        <Bar data={revenueChartData} options={{ maintainAspectRatio: false }} />
                                    ) : (
                                        <Line data={revenueChartData} options={{ maintainAspectRatio: false }} />
                                    )}
                                </div>
                            </div>

                            <div className="bg-slate-900 border border-slate-800 p-6 rounded-2xl space-y-4">
                                <h3 className="font-bold text-sm">Loaded users by role</h3>
                                <div className="h-64 flex items-center justify-center">
                                    <Doughnut data={roleDistributionData} options={{ maintainAspectRatio: false }} />
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                {/* TAB 2: PRODUCTS */}
                {activeTab === 'products' && hasPermission('edit_products') && (
                    <div className="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-4">
                        <div className="flex justify-between items-center">
                            <h3 className="font-bold">Product Catalog</h3>
                            <button
                                onClick={() => setProductModal({ title: '', description: '', price: '', image: '' })}
                                className="flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold"
                            >
                                <Plus className="w-4 h-4" /> Add Product
                            </button>
                        </div>

                        <table className="w-full text-left text-sm">
                            <thead className="text-xs text-slate-400 border-b border-slate-800">
                                <tr>
                                    <th className="py-3">Image</th>
                                    <th className="py-3">Title</th>
                                    <th className="py-3">Price</th>
                                    <th className="py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-800">
                                {products.map((p) => (
                                    <tr key={p.id}>
                                        <td className="py-3">
                                            <img src={p.image} alt={p.title} className="w-10 h-10 rounded-lg object-cover bg-slate-800" />
                                        </td>
                                        <td className="py-3 font-medium">{p.title} <span className="text-xs text-slate-400">({p.status || "legacy"})</span></td>
                                        <td className="py-3">${Number(p.price).toFixed(2)}</td>
                                        <td className="py-3 text-right space-x-2">
                                            {['draft', 'legacy'].includes(p.status) && <button className="text-xs text-green-400" onClick={() => publishProduct(p.id)}>Publish</button>}
                                            <button
                                                disabled={p.status === 'archived'}
                                                onClick={() => setProductModal(p)}
                                                className="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300"
                                            >
                                                <Edit3 className="w-4 h-4" />
                                            </button>
                                            <button
                                                disabled={p.status === 'archived'}
                                                onClick={() => deleteProduct(p.id)}
                                                className="p-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-400"
                                            >
                                                <Trash2 className="w-4 h-4" />
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* TAB 3: ORDERS */}
                {activeTab === 'orders' && hasPermission('view_orders') && (
                    <div className="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-4">
                        <div className="flex justify-between items-center">
                            <h3 className="font-bold">Customer Orders</h3>
                            {hasPermission('export_orders') && <button
                                onClick={exportOrdersCsv}
                                className="flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-xs font-semibold text-white"
                            >
                                <Download className="w-4 h-4" /> Export CSV
                            </button>}
                        </div>

                        <table className="w-full text-left text-sm">
                            <thead className="text-xs text-slate-400 border-b border-slate-800">
                                <tr>
                                    <th className="py-3">ID</th>
                                    <th className="py-3">Customer</th>
                                    <th className="py-3">Email</th>
                                    <th className="py-3">Status</th><th className="py-3">Recorded total</th>
                                    <th className="py-3 text-right">Inspect</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-800">
                                {orders.map((o) => (
                                    <tr key={o.id}>
                                        <td className="py-3">#{o.id}</td>
                                        <td className="py-3">{o.name || `${o.first_name || ''} ${o.last_name || ''}`}</td>
                                        <td className="py-3 text-slate-400">{o.email}</td>
                                        <td className="py-3 text-xs">{o.status?.replaceAll("_", " ")}</td><td className="py-3 font-semibold">{o.currency || "Unverified"} {Number(o.total || 0).toFixed(2)}</td>
                                        <td className="py-3 text-right">
                                            <button
                                                onClick={() => viewOrderDetails(o.id)}
                                                className="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-indigo-400"
                                            >
                                                <Eye className="w-4 h-4" />
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* TAB 4: USERS */}
                {activeTab === 'users' && user.is_administrator && (
                    <div className="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-4">
                        <div className="flex justify-between items-center">
                            <h3 className="font-bold">Users Directory</h3>
                            <button
                                onClick={() =>
                                    setUserModal({ first_name: '', last_name: '', email: '', role_id: roles.find(r => r.name === 'Customer')?.id || '', password: '', password_confirmation: '' })
                                }
                                className="flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold"
                            >
                                <Plus className="w-4 h-4" /> Add User
                            </button>
                        </div>

                        <table className="w-full text-left text-sm">
                            <thead className="text-xs text-slate-400 border-b border-slate-800">
                                <tr>
                                    <th className="py-3">Name</th>
                                    <th className="py-3">Email</th>
                                    <th className="py-3">Role</th>
                                    <th className="py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-800">
                                {users.map((u) => (
                                    <tr key={u.id}>
                                        <td className="py-3">{u.first_name} {u.last_name}</td>
                                        <td className="py-3 text-slate-400">{u.email}</td>
                                        <td className="py-3">
                                            <span className="px-2.5 py-1 rounded-full text-xs bg-indigo-500/10 text-indigo-400">
                                                {u.role?.name || 'User'}
                                            </span>
                                        </td>
                                        <td className="py-3 text-right space-x-2">
                                            <button
                                                disabled={u.is_administrator}
                                                onClick={() =>
                                                    setUserModal({
                                                        id: u.id,
                                                        first_name: u.first_name,
                                                        last_name: u.last_name,
                                                        email: u.email,
                                                        role_id: u.role?.id || "",
                                                    })
                                                }
                                                className="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700"
                                            >
                                                <Edit3 className="w-4 h-4" />
                                            </button>
                                            <button
                                                disabled={u.is_administrator} onClick={() => deleteUser(u.id)}
                                                className="p-1.5 rounded-lg bg-rose-500/10 text-rose-400"
                                            >
                                                <Trash2 className="w-4 h-4" />
                                            </button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {/* TAB 5: ROLES & PERMISSIONS */}
                {activeTab === 'roles' && user.is_administrator && (
                    <div className="bg-slate-900 border border-slate-800 rounded-2xl p-6 space-y-4">
                        <div className="flex justify-between items-center">
                            <h3 className="font-bold">RBAC Roles & Permissions</h3>
                            <button
                                onClick={() => setRoleModal({ name: '', permissions: [] })}
                                className="flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-xs font-semibold"
                            >
                                <Plus className="w-4 h-4" /> New Role
                            </button>
                        </div>

                        <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                            {roles.map((r) => (
                                <div key={r.id} className="bg-slate-950 border border-slate-800 p-4 rounded-xl space-y-3">
                                    <div className="flex justify-between items-center">
                                        <h4 className="font-bold">{r.name}</h4>
                                        <div className="space-x-1">
                                            <button
                                                disabled={Boolean(r.system_key)}
                                                onClick={() =>
                                                    setRoleModal({
                                                        id: r.id,
                                                        name: r.name,
                                                        permissions: (r.permissions || []).map((p) => p.id),
                                                    })
                                                }
                                                className="p-1.5 rounded bg-slate-800 text-slate-300"
                                            >
                                                <Edit3 className="w-3.5 h-3.5" />
                                            </button>
                                            <button
                                                disabled={Boolean(r.system_key)} onClick={() => deleteRole(r.id)}
                                                className="p-1.5 rounded bg-rose-500/10 text-rose-400"
                                            >
                                                <Trash2 className="w-3.5 h-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        {(r.permissions || []).map((p) => (
                                            <span
                                                key={p.id}
                                                className="text-[11px] px-2 py-0.5 rounded bg-slate-900 border border-slate-800 text-slate-400"
                                            >
                                                {p.name}
                                            </span>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                )}

                {/* TAB 6: PROFILE SETTINGS */}
                {activeTab === 'profile' && (
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <form
                            onSubmit={handleUpdateInfo}
                            className="bg-slate-900 border border-slate-800 p-6 rounded-2xl space-y-4"
                        >
                            <h3 className="font-bold">Update Profile Info (PUT /api/v1/user/info)</h3>
                            <input
                                placeholder="First Name"
                                value={profileInfo.first_name}
                                onChange={(e) => setProfileInfo({ ...profileInfo, first_name: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm"
                            />
                            <input
                                placeholder="Last Name"
                                value={profileInfo.last_name}
                                onChange={(e) => setProfileInfo({ ...profileInfo, last_name: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm"
                            />
                            <input
                                type="email"
                                placeholder="Email"
                                value={profileInfo.email}
                                onChange={(e) => setProfileInfo({ ...profileInfo, email: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm"
                            />
                            <input type="password" autoComplete="current-password" placeholder="Current password (required for email changes)"
                                value={profileInfo.current_password}
                                onChange={(e) => setProfileInfo({ ...profileInfo, current_password: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm" />
                            <button className="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-semibold">
                                Save Changes
                            </button>
                        </form>

                        <form
                            onSubmit={handleUpdatePassword}
                            className="bg-slate-900 border border-slate-800 p-6 rounded-2xl space-y-4"
                        >
                            <h3 className="font-bold">Change Password (PUT /api/v1/user/password)</h3>
                            <input required type="password" autoComplete="current-password" placeholder="Current Password"
                                value={passwordForm.current_password}
                                onChange={(e) => setPasswordForm({ ...passwordForm, current_password: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm" />
                            <input
                                type="password"
                                placeholder="New Password"
                                value={passwordForm.password}
                                onChange={(e) => setPasswordForm({ ...passwordForm, password: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm"
                            />
                            <input
                                type="password"
                                placeholder="Confirm Password"
                                value={passwordForm.password_confirmation}
                                onChange={(e) => setPasswordForm({ ...passwordForm, password_confirmation: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-4 py-2.5 text-sm"
                            />
                            <button className="px-4 py-2.5 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-semibold">
                                Update Password
                            </button>
                        </form>
                    </div>
                )}
            </main>

            {/* MODAL: CREATE / EDIT PRODUCT */}
            {productModal && (
                <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4">
                    <form
                        onSubmit={saveProduct}
                        className="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full p-6 space-y-4"
                    >
                        <div className="flex justify-between items-center">
                            <h3 className="font-bold">{productModal.id ? 'Edit Product' : 'Create Product'}</h3>
                            <button type="button" onClick={() => setProductModal(null)}>
                                <X className="w-4 h-4 text-slate-400" />
                            </button>
                        </div>
                        <input
                            required
                            placeholder="Product Title"
                            value={productModal.title}
                            onChange={(e) => setProductModal({ ...productModal, title: e.target.value })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm"
                        />
                        <textarea
                            placeholder="Description"
                            value={productModal.description || ''}
                            onChange={(e) => setProductModal({ ...productModal, description: e.target.value })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm"
                        />
                        <input
                            required
                            type="number"
                            step="0.01"
                            placeholder="Price"
                            value={productModal.price}
                            onChange={(e) => setProductModal({ ...productModal, price: e.target.value })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm"
                        />
                        <div className="flex gap-2">
                            <input
                                placeholder="Image URL"
                                value={productModal.image || ''}
                                onChange={(e) => setProductModal({ ...productModal, image: e.target.value })}
                                className="flex-1 bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm"
                            />
                            <label className="px-3 py-2 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-semibold cursor-pointer flex items-center gap-1">
                                <Upload className="w-3.5 h-3.5" /> Upload
                                <input type="file" onChange={handleImageUpload} className="hidden" />
                            </label>
                        </div>
                        <button className="w-full py-2.5 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-semibold">
                            Save Product
                        </button>
                    </form>
                </div>
            )}

            {/* MODAL: CREATE / EDIT USER */}
            {userModal && (
                <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4">
                    <form
                        onSubmit={saveUser}
                        className="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full p-6 space-y-4"
                    >
                        <div className="flex justify-between items-center">
                            <h3 className="font-bold">{userModal.id ? 'Edit User' : 'Create User'}</h3>
                            <button type="button" onClick={() => setUserModal(null)}>
                                <X className="w-4 h-4 text-slate-400" />
                            </button>
                        </div>
                        <input
                            required
                            placeholder="First Name"
                            value={userModal.first_name}
                            onChange={(e) => setUserModal({ ...userModal, first_name: e.target.value })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm"
                        />
                        <input
                            required
                            placeholder="Last Name"
                            value={userModal.last_name}
                            onChange={(e) => setUserModal({ ...userModal, last_name: e.target.value })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm"
                        />
                        <input
                            required
                            type="email"
                            placeholder="Email"
                            value={userModal.email}
                            onChange={(e) => setUserModal({ ...userModal, email: e.target.value })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm"
                        />
                        {!userModal.id && <>
                            <input required type="password" minLength={12} autoComplete="new-password" placeholder="Password (12+ characters)"
                                value={userModal.password} onChange={e => setUserModal({ ...userModal, password: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm" />
                            <input required type="password" minLength={12} autoComplete="new-password" placeholder="Confirm password"
                                value={userModal.password_confirmation} onChange={e => setUserModal({ ...userModal, password_confirmation: e.target.value })}
                                className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm" />
                        </>}
                        <select required
                            value={userModal.role_id}
                            onChange={(e) => setUserModal({ ...userModal, role_id: Number(e.target.value) })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm"
                        >
                            <option value="">Select role</option>
                            {roles.filter(r => r.system_key !== 'admin').map((r) => (
                                <option key={r.id} value={r.id}>
                                    {r.name}
                                </option>
                            ))}
                        </select>
                        <button className="w-full py-2.5 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-semibold">
                            Save User
                        </button>
                    </form>
                </div>
            )}

            {/* MODAL: CREATE / EDIT ROLE */}
            {roleModal && (
                <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4">
                    <form
                        onSubmit={saveRole}
                        className="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full p-6 space-y-4"
                    >
                        <div className="flex justify-between items-center">
                            <h3 className="font-bold">{roleModal.id ? 'Edit Role' : 'Create Role'}</h3>
                            <button type="button" onClick={() => setRoleModal(null)}>
                                <X className="w-4 h-4 text-slate-400" />
                            </button>
                        </div>
                        <input
                            required
                            placeholder="Role Name"
                            value={roleModal.name}
                            onChange={(e) => setRoleModal({ ...roleModal, name: e.target.value })}
                            className="w-full bg-slate-950 border border-slate-800 rounded-xl px-3.5 py-2 text-sm"
                        />
                        <div className="space-y-2 max-h-48 overflow-y-auto p-2 bg-slate-950 rounded-xl border border-slate-800">
                            {permissions.map((perm) => {
                                const checked = roleModal.permissions.includes(perm.id);
                                return (
                                    <label key={perm.id} className="flex items-center gap-2 text-xs cursor-pointer">
                                        <input
                                            type="checkbox"
                                            checked={checked}
                                            onChange={() => {
                                                const next = checked
                                                    ? roleModal.permissions.filter((id) => id !== perm.id)
                                                    : [...roleModal.permissions, perm.id];
                                                setRoleModal({ ...roleModal, permissions: next });
                                            }}
                                        />
                                        <span>{perm.name}</span>
                                    </label>
                                );
                            })}
                        </div>
                        <button className="w-full py-2.5 bg-indigo-600 hover:bg-indigo-500 rounded-xl text-xs font-semibold">
                            Save Role
                        </button>
                    </form>
                </div>
            )}

            {/* MODAL: ORDER ITEMS INSPECTOR */}
            {selectedOrder && (
                <div className="fixed inset-0 z-50 bg-black/60 flex items-center justify-center p-4">
                    <div className="bg-slate-900 border border-slate-800 rounded-2xl max-w-md w-full p-6 space-y-4">
                        <div className="flex justify-between items-center">
                            <h3 className="font-bold">Order #{selectedOrder.id} Items</h3>
                            <button onClick={() => setSelectedOrder(null)}>
                                <X className="w-4 h-4 text-slate-400" />
                            </button>
                        </div>
                        <div className="divide-y divide-slate-800 text-sm">
                            {(selectedOrder.orderItems || []).map((item) => (
                                <div key={item.id} className="py-2.5 flex justify-between">
                                    <span>
                                        {item.product_title} <strong className="text-slate-400">x{item.quantity}</strong>
                                    </span>
                                    <span>${Number(item.price).toFixed(2)}</span>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            )}
        </div>
    );
}