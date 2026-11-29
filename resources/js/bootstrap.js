import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';


window.axios.defaults.headers.common['Accept'] = 'application/json';
window.axios.defaults.withCredentials = true; // Crucial for TokenFromCookie middleware 

// Automatically attach Bearer token if stored in localStorage (hybrid support)
window.axios.interceptors.request.use((config) => {
    const token = localStorage.getItem('api_token');
    if (token && !config.headers.Authorization) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
});