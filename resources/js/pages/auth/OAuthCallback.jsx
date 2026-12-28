import React from 'react';
import { Navigate } from 'react-router-dom';

// No browser bearer tokens are accepted, even through old callback URLs.
export default function OAuthCallback() {
    return <Navigate to="/login" replace />;
}
