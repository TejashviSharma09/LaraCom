import { Component, type ReactNode } from 'react';
import { Link, Navigate, Outlet, useLocation } from 'react-router-dom';
import { ApiError } from './api';
import { useSession, useSessionActions } from './session';

export function ErrorNotice({ error }: { error: unknown }) {
  if (!error) return null;
  return <div role="alert" className="notice error"><p>{error instanceof Error ? error.message : 'Something went wrong.'}</p>
    {error instanceof ApiError && Object.entries(error.fields).map(([field, messages]) => <p key={field}>{field}: {messages.join(' ')}</p>)}</div>;
}
export function Loading() { return <p role="status" className="notice">Loading…</p>; }
export function Empty({ children }: {children: ReactNode}) { return <p className="notice">{children}</p>; }
export function NotFound() { return <section className="panel"><h1>Page not found</h1><Link to="/">Return to shop</Link></section>; }
export class ErrorBoundary extends Component<{ children: ReactNode }, { failed: boolean }> {
  state = { failed: false };
  static getDerivedStateFromError() { return { failed: true }; }
  render() { return this.state.failed ? <section className="panel" role="alert"><h1>Page could not load</h1><button onClick={() => location.reload()}>Reload page</button></section> : this.props.children; }
}
export function RequireSession({ admin = false, verified = true }: { admin?: boolean; verified?: boolean }) {
  const session = useSession(); const location = useLocation();
  if (session.isPending) return <Loading/>;
  if (session.error) return <ErrorNotice error={session.error}/>;
  if (!session.data) return <Navigate to="/login" state={{ from: location.pathname }} replace/>;
  if (verified && !session.data.email_verified_at) return <Navigate to="/verify-email" replace/>;
  if (admin && !session.data.can_access_admin) return <p role="alert">Access denied.</p>;
  return <Outlet/>;
}
export function Layout() {
  const session = useSession(), actions = useSessionActions();
  return <div className="commerce">
    <a className="skip" href="#main">Skip to content</a>
    <header className="site-header"><Link className="wordmark" to="/">LaraCom</Link><nav aria-label="Primary">
      <Link to="/">Shop</Link><Link to="/cart">Cart</Link>
      {session.data ? <Link to="/account">Account</Link> : <Link to="/login">Sign in</Link>}
      {session.data?.can_access_admin && <Link to="/admin">Staff</Link>}
      {session.data && <button onClick={async () => { try { await actions.logout(); location.assign('/'); } catch { location.reload(); } }}>Sign out</button>}
    </nav></header>
    <main id="main" className="content" tabIndex={-1}><Outlet/></main>
  </div>;
}
export function Pager({ page, last, change }: {page: number; last: number; change: (value: number) => void}) {
  return <nav aria-label="Pagination" className="actions"><button disabled={page <= 1} onClick={() => change(page-1)}>Previous</button>
    <span>Page {page} of {last}</span><button disabled={page >= last} onClick={() => change(page+1)}>Next</button></nav>;
}
