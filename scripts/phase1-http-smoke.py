"""Live HTTP checks for the disposable Phase 1 CI application, never production."""
import http.cookiejar
import json
import sys
import urllib.error
import urllib.parse
import urllib.request

BASE = sys.argv[1] if len(sys.argv) > 1 else "http://127.0.0.1:8765"
url = urllib.parse.urlsplit(BASE)
if url.scheme != "http" or url.hostname != "127.0.0.1" or url.path or url.query or url.fragment:
    raise SystemExit("Use the disposable loopback HTTP server only.")


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, req, fp, code, msg, headers, newurl):
        return None


class Browser:
    def __init__(self):
        self.cookies = http.cookiejar.CookieJar()
        self.client = urllib.request.build_opener(
            urllib.request.ProxyHandler({}), NoRedirect(),
            urllib.request.HTTPCookieProcessor(self.cookies),
        )

    def token(self):
        return next(urllib.parse.unquote(c.value) for c in self.cookies if c.name == "XSRF-TOKEN")

    def request(self, method, path, expected, data=None, token=None):
        headers = {"Accept": "application/json", "Origin": BASE,
                   "Referer": BASE + "/", "Content-Type": "application/json"}
        if token is not None:
            headers["X-XSRF-TOKEN"] = token
        req = urllib.request.Request(BASE + path, headers=headers, method=method,
                                     data=None if data is None else json.dumps(data).encode())
        try:
            with self.client.open(req, timeout=10) as response:
                actual = response.status
                body = response.read()
        except urllib.error.HTTPError as exc:
            actual = exc.code
            body = exc.read()
        if actual != expected:
            raise AssertionError(f"{method} {path}: expected {expected}, received {actual}")
        print(f"PASS {method} {path}: {actual}")
        return json.loads(body) if body and actual == 200 and path == "/api/v1/user" else None


browser = Browser()
browser.request("GET", "/api/v1/user", 401)
browser.request("GET", "/sanctum/csrf-cookie", 204)
browser.request("POST", "/api/v1/login", 419, {})
browser.request("POST", "/api/v1/login", 419, {}, "not-a-valid-token")
other = Browser()
other.request("GET", "/sanctum/csrf-cookie", 204)
browser.request("POST", "/api/v1/login", 419, {}, other.token())
browser.request("POST", "/api/v1/login", 422, {}, browser.token())
browser.request("POST", "/api/v1/login", 200, {
    "email": "phase1-smoke@example.test", "password": "CI-only-Phase1!482",
}, browser.token())
body = browser.request("GET", "/api/v1/user", 200)
if body["data"]["email"] != "phase1-smoke@example.test":
    raise AssertionError("Unexpected authenticated identity")
other.request("GET", "/api/v1/user", 401)
browser.request("POST", "/api/v1/logout", 419, {})
browser.request("GET", "/api/v1/user", 200)
browser.request("POST", "/api/v1/logout", 200, {}, browser.token())
browser.request("GET", "/api/v1/user", 401)
for path in ("stripe/intent", "paypal/create", "paypal/capture", "razorpay/order", "razorpay/verify"):
    browser.request("POST", "/api/v1/payments/" + path, 503, {})
