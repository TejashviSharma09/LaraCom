// Remove retired legacy browser storage. Session cookies and the server cart are authoritative.
try { localStorage.removeItem('api_token'); localStorage.removeItem('shop_cart'); } catch { /* private browsing */ }
