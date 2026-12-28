import React from 'react';
import { Navigate, useLocation } from 'react-router-dom';
import { useAuth } from '../context/AuthContext';
import { ShieldAlert, Loader2 } from 'lucide-react';

export default function AdminRoute({
    children,
    allowedRoles = ['Admin', 'Editor', 'Shop Manager'],
    requiredPermission = null,
}) {
    const { user, loading, hasRole, hasPermission } = useAuth();
    const location = useLocation();

    if (loading) {
        return (
            <div className="min-h-screen bg-slate-950 flex flex-col items-center justify-center text-slate-300 gap-3">
                <Loader2 className="w-8 h-8 animate-spin text-indigo-500" />
                <p className="text-sm font-medium">Verifying security credentials...</p>
            </div>
        );
    }

    // Not logged in -> send to Login page and preserve intended destination
    if (!user) {
        return <Navigate to="/login" state={{ from: location }} replace />;
    }

    if (!user.email_verified_at) {
        return <Navigate to="/verify-email" replace />;
    }

    // Check role and optional specific permission
    const roleAuthorized = hasRole(allowedRoles);
    const permAuthorized = requiredPermission ? hasPermission(requiredPermission) : true;

    if (!roleAuthorized || !permAuthorized) {
        return (
            <div className="min-h-screen bg-slate-950 flex items-center justify-center p-6 text-slate-100">
                <div className="max-w-md w-full bg-slate-900 border border-slate-800 rounded-2xl p-8 text-center space-y-4">
                    <div className="w-14 h-14 bg-rose-500/10 text-rose-400 rounded-full flex items-center justify-center mx-auto">
                        <ShieldAlert className="w-7 h-7" />
                    </div>
                    <h2 className="text-xl font-bold">Access Restricted</h2>
                    <p className="text-sm text-slate-400">
                        Your account role (<span className="text-slate-200 font-semibold">{user.role?.name || 'Customer'}</span>) does not have permission to access the Administration Portal.
                    </p>
                    <div className="pt-2">
                        <a
                            href="/"
                            className="inline-block px-5 py-2.5 bg-indigo-600 hover:bg-indigo-500 text-white text-sm font-medium rounded-xl transition"
                        >
                            Return to Storefront
                        </a>
                    </div>
                </div>
            </div>
        );
    }

    return children;
}