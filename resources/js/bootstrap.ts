import axios from 'axios';
// Compatibility while remaining legacy pages are migrated; same-origin session only.
axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';
axios.defaults.headers.common.Accept = 'application/json';
axios.defaults.withCredentials = true;
axios.defaults.withXSRFToken = true;
try { localStorage.removeItem('api_token'); } catch { /* private browsing */ }
