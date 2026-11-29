import React, { useEffect } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { useAuth } from '../../context/AuthContext';
import { Loader2 } from 'lucide-react';

export default function OAuthCallback() {
    const [searchParams] = useSearchParams();
    const navigate = useNavigate();
    const { fetchUser } = useAuth();

    useEffect(() => {
        const token = searchParams.get('token');
        const error = searchParams.get('error');

        if (error || !token) {
            navigate('/login?error=Social authentication failed', { replace: true });
            return;
        }

        // Save token for axios interceptor and refresh AuthContext user
        localStorage.setItem('api_token', token);
        fetchUser().then(() => {
            navigate('/', { replace: true });
        });
    }, [searchParams, fetchUser, navigate]);

    return (
        <div className="min-h-screen bg-slate-950 text-slate-100 flex flex-col items-center justify-center gap-3">
            <Loader2 className="w-8 h-8 animate-spin text-indigo-500" />
            <p className="text-sm text-slate-400">Completing social sign-in...</p>
        </div>
    );
}