import { t } from "../lib/i18n";
import { NavLink, useNavigate } from 'react-router-dom';
import { createContext, useContext, useEffect, useRef, useState } from 'react';
import { BarChart3, BookOpen, ClipboardCheck, FileHeart, Users, CreditCard, Headset, LayoutDashboard, LogOut, MessageCircleHeart, Send, Sparkles, UserPlus, Wallet, Bell, Menu, X } from 'lucide-react';
import { api } from '../lib/api';
import { useAuth } from '../lib/auth';
import Modal from './Modal';
const NAV = {
  customer: [['/member', 'My Plan', LayoutDashboard], ['/member/pay', 'Pay', CreditCard], ['/member/payments', 'Payment History', Wallet], ['/member/claims', 'Claims', FileHeart], ['/assistant', 'Samaritan AI', MessageCircleHeart]],
  agent: [['/agent', 'My Clients', LayoutDashboard], ['/agent/members', 'Members', Users], ['/enroll/new', 'Enroll Client', UserPlus], ['/agent/remit', 'Remit', Send], ['/agent/payments', 'Collections', Wallet], ['/agent/claims', 'Claims', FileHeart], ['/assistant', 'Samaritan AI', MessageCircleHeart]],
  admin: [['/staff', 'Dashboard', LayoutDashboard], ['/staff/members', 'Members', Users], ['/staff/payments', 'Payments', CreditCard], ['/staff/remittances', 'Remittances', Send], ['/staff/claims', 'Claims', FileHeart], ['/staff/reports', 'Reports', BarChart3], ['/enroll/new', 'Enroll Client', UserPlus], ['/staff/livechat', 'Live Chat', Headset], ['/staff/approvals', 'AI Approvals', ClipboardCheck], ['/assistant', 'AI Agent Console', Sparkles], ['/staff/knowledge', 'Knowledge Articles', BookOpen]],
  manager: [['/staff', 'Dashboard', LayoutDashboard], ['/staff/members', 'Members', Users], ['/staff/remittances', 'Remittances', Send], ['/staff/claims', 'Claims', FileHeart], ['/staff/reports', 'Reports', BarChart3], ['/enroll/new', 'Walk-in Enrollment', UserPlus], ['/staff/payments', 'Collections', CreditCard], ['/staff/livechat', 'Live Chat', Headset], ['/assistant', 'AI Agent Console', Sparkles]]
};
NAV.customer.push(['/plan-upgrades', 'Plan upgrades', FileHeart], ['/transfers', 'Beneficiaries & Transfers', Users]);
NAV.admin.push(['/services', 'Service schedules', FileHeart], ['/transfers', 'Plan transfers', Users], ['/plan-upgrades', 'Plan upgrades', FileHeart], ['/administration', 'Administration', BookOpen]);
NAV.manager.push(['/services', 'Service schedules', FileHeart]);
NAV.driver = [['/services', 'Assigned services', FileHeart], ['/assistant', 'Samaritan AI', MessageCircleHeart]];
NAV.superadmin = NAV.admin;
export function Brand({
  light, compact = false
}) {
  return <div className="flex items-center gap-3">
      <img src="/samaritan-logo.png" alt="Samaritan logo" className={`h-11 w-11 rounded-full object-contain ${light ? 'bg-ivory p-0.5' : ''}`} data-testid="brand-logo" />
      <div className="leading-tight">
        <div className={`font-display text-lg ${light ? 'text-ivory' : 'text-ink'}`}>Samaritan</div>
        <div className={`${compact ? 'hidden' : ''} text-[10px] uppercase tracking-[.22em] ${light ? 'text-ivory/60' : 'text-ink-3'}`}>{t("Funeral Services \xB7 AI-Assistant")}</div>
      </div>
    </div>;
}
const UnreadNotificationsContext = createContext([]);

export function useUnreadNotifications() {
  return useContext(UnreadNotificationsContext);
}

export default function Layout({ children }) {
  const { user, logout } = useAuth();
  const nav = useNavigate();
  const items = NAV[user.role] || [['/assistant', 'Samaritan AI', MessageCircleHeart]];
  const [notices, setNotices] = useState([]);
  const [unread, setUnread] = useState(0);
  const [showNotices, setShowNotices] = useState(false);
  const [noticeError, setNoticeError] = useState('');
  const [noticeRefresh, setNoticeRefresh] = useState(0);
  const noticeRevision = useRef(0);
  const reading = useRef(new Set());
  const [waiting, setWaiting] = useState(0);
  const [confirmLogout, setConfirmLogout] = useState(false);
  const [signingOut, setSigningOut] = useState(false);
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const signOut = async () => {
    if (signingOut) return;
    setSigningOut(true);
    try {
      await logout();
      nav('/login', { replace: true });
    } finally {
      setSigningOut(false);
      setConfirmLogout(false);
    }
  };
  const staff = ['admin', 'superadmin', 'manager'].includes(user.role);
  useEffect(() => {
    let active = true;
    const tick = async () => {
      const revision = ++noticeRevision.current;
      try {
        const [messages, count] = await Promise.all([api('/notifications'), api('/notifications/unread-count')]);
        if (active && revision === noticeRevision.current) {
          setNotices(messages.filter(message => !message.is_read));
          setUnread(count.count);
          setNoticeError('');
        }
      } catch (error) {
        if (active && revision === noticeRevision.current) setNoticeError(error.message);
      }
    };
    tick(); const timer = setInterval(tick, 15000);
    return () => { active = false; clearInterval(timer); };
  }, [user.id, noticeRefresh]);
  useEffect(() => {
    if (!staff) return undefined;
    let active = true;
    const tick = () => api('/livechat/count').then(d => { if (active) setWaiting(d.waiting); }).catch(() => {});
    tick(); const timer = setInterval(tick, 6000);
    return () => { active = false; clearInterval(timer); };
  }, [staff]);
  useEffect(() => {
    if (showNotices) document.getElementById('notifications-panel')?.scrollIntoView?.({block:'start'});
  }, [showNotices]);
  const markRead = async (id) => {
    if (reading.current.has(id)) return;
    reading.current.add(id);

    try {
      await api(`/notifications/${id}/read`, { method: 'POST' });
      noticeRevision.current++;
      setNotices(rows => rows.filter(row => row.id !== id));
      setUnread(count => Math.max(0, count - 1));
      setNoticeError('');
      setNoticeRefresh(refresh => refresh + 1);
    } catch (error) {
      setNoticeError(error.message);
    } finally {
      reading.current.delete(id);
    }
  };
  useEffect(() => {
    if (!sidebarOpen) return;
    const onKeyDown = (event) => {
      if (event.key === 'Escape') setSidebarOpen(false);
    };
    document.addEventListener('keydown', onKeyDown);
    return () => document.removeEventListener('keydown', onKeyDown);
  }, [sidebarOpen]);
  return <div className="min-h-screen md:flex">
    <header className="print:hidden md:hidden sticky top-0 z-30 flex items-center justify-between gap-3 bg-ink text-ivory px-4 py-3">
      <button type="button" onClick={() => setSidebarOpen(true)} aria-label="Open navigation menu" aria-controls="mobile-sidebar" aria-expanded={sidebarOpen} className="grid h-10 w-10 shrink-0 place-items-center rounded-lg border border-ivory/20" data-testid="mobile-menu-button"><Menu size={22}/></button>
      <div className="min-w-0 flex-1"><Brand light compact/></div>
      <button type="button" onClick={() => setShowNotices(value => !value)} aria-label={`${t('Notifications')}, ${unread} ${t('Unread notifications')}`} className="relative grid h-10 w-10 shrink-0 place-items-center rounded-full border border-ivory/20"><Bell size={20}/>{unread > 0 && <span className="absolute -top-1 -right-1 rounded-full bg-rust px-1.5 text-[10px] text-white">{unread > 99 ? '99+' : unread}</span>}</button>
    </header>
    {sidebarOpen && <button type="button" aria-label="Close navigation menu" className="fixed inset-0 z-40 bg-black/50 md:hidden print:hidden" onClick={() => setSidebarOpen(false)} />}

    <aside id="mobile-sidebar" className={`print:hidden fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] bg-ink text-ivory flex flex-col gap-6 p-5 shadow-2xl transition-transform duration-200 md:translate-x-0 md:shadow-none md:w-64 md:shrink-0 md:sticky md:top-0 md:h-screen ${sidebarOpen ? 'translate-x-0' : '-translate-x-full'}`} data-testid="sidebar">
      <div className="flex shrink-0 items-center justify-between gap-2" data-testid="sidebar-topbar"><Brand light compact/>
        <button type="button" onClick={() => setSidebarOpen(false)} aria-label="Close sidebar" className="md:hidden ml-auto grid h-9 w-9 place-items-center rounded-lg border border-ivory/20"><X size={20}/></button>
        <button type="button" onClick={() => setShowNotices(value => !value)} aria-label={`${t('Notifications')}, ${unread} ${t('Unread notifications')}`} title={t('Notifications')} aria-expanded={showNotices} aria-controls="notifications-panel" data-testid="sidebar-notifications" className={`relative h-10 w-10 shrink-0 grid place-items-center rounded-full border border-ivory/20 focus-visible:outline focus-visible:outline-2 focus-visible:outline-brass ${showNotices ? 'bg-ivory/15 text-white' : 'text-ivory/80 hover:bg-ivory/10 hover:text-white'}`}>
          <Bell size={20} aria-hidden="true"/>
          {unread > 0 && <span className="absolute -top-1 -right-1 min-w-5 rounded-full bg-rust text-white text-[10px] px-1.5 py-0.5 font-mono leading-tight text-center" data-testid="notifications-unread-badge" aria-label={`${unread} ${t('Unread notifications')}`}>{unread > 99 ? '99+' : unread}</span>}
        </button>
      </div>
      <nav aria-label={t('Main navigation')} className="flex flex-col gap-1 flex-1 min-h-0 overflow-y-auto">
        {items.map(([to, label, Icon]) => <NavLink key={to} to={to} end onClick={() => setSidebarOpen(false)} data-testid={`nav-${label.toLowerCase().replace(/\s+/g, '-')}`} className={({ isActive }) => `flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm whitespace-nowrap transition-colors ${isActive ? 'bg-ivory/10 text-white' : 'text-ivory/70 hover:text-white hover:bg-ivory/5'}`}>
          <Icon size={17} aria-hidden="true"/> {t(label)}
          {to === '/staff/livechat' && waiting > 0 && <span className="ml-auto rounded-full bg-rust text-white text-[10px] px-1.5 font-mono" data-testid="livechat-badge">{waiting}</span>}
        </NavLink>)}
        <button type="button" onClick={() => { setShowNotices(value => !value); setSidebarOpen(false); }} aria-expanded={showNotices} aria-controls="notifications-panel" data-testid="sidebar-notifications-menu" className={`flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm whitespace-nowrap text-left ${showNotices ? 'bg-ivory/10 text-white' : 'text-ivory/70 hover:text-white hover:bg-ivory/5'}`}><Bell size={17} aria-hidden="true"/>{t('Notifications')}{unread > 0 && <span className="ml-auto rounded-full bg-rust text-white text-[10px] px-2 py-0.5 font-mono">{unread > 99 ? '99+' : unread}</span>}</button>

      </nav>
      <div className="border-t border-ivory/10 pt-4">
        <div className="text-sm" data-testid="sidebar-user-name">{user.full_name}</div>
        <div className="text-[11px] uppercase tracking-[.18em] text-brass mt-0.5" data-testid="sidebar-user-role">{user.role}</div>
        <button type="button" onClick={() => setConfirmLogout(true)} className="mt-3 flex items-center gap-2 text-xs text-ivory/70 hover:text-white" data-testid="logout-button"><LogOut size={14}/>{t('Sign out')}</button>
      </div>
    </aside>
    <main className="flex-1 min-w-0 p-5 md:p-10 print:p-0">
      {showNotices && <section id="notifications-panel" aria-label={t('Notifications')} className="card p-5 mb-6 print:hidden" data-testid="notifications-panel">
        <div className="flex items-center justify-between mb-4"><h2 className="font-display text-2xl">{t('Notifications')}</h2><button type="button" className="btn-ghost !py-1.5" onClick={() => setShowNotices(false)}>{t('Close')}</button></div>
        {noticeError && <p role="alert" className="text-rust">{noticeError}</p>}
        <div className="space-y-3">{notices.map(notice => <article key={notice.id} className="rounded-xl border border-brass/50 bg-brass-soft/20 p-4">
          <h3 className="font-medium">{notice.title}</h3><p className="text-sm mt-1">{notice.message}</p>
          <div className="flex items-center justify-between gap-3 mt-2"><time className="text-xs text-ink-3">{new Date(notice.created_at).toLocaleString()}</time><button type="button" className="btn-ghost !py-1.5" onClick={() => markRead(notice.id)}>{t('Mark read')}</button></div>
        </article>)}{!notices.length && !noticeError && <p className="text-ink-3">{t('No notifications.')}</p>}</div>
      </section>}
      <UnreadNotificationsContext.Provider value={notices}>{children}</UnreadNotificationsContext.Provider>
    </main>
    {confirmLogout && <Modal title="Confirm sign out" testid="logout-confirmation" onClose={() => { if (!signingOut) setConfirmLogout(false); }}>
      <p className="text-ink-3">{t('Are you sure you want to sign out?')}</p>
      <div className="mt-6 flex justify-end gap-2">
        <button type="button" className="btn-ghost" disabled={signingOut} onClick={() => setConfirmLogout(false)}>{t('Cancel')}</button>
        <button type="button" className="btn-ink" disabled={signingOut} onClick={signOut} data-testid="confirm-logout-button">{t(signingOut ? 'Signing out…' : 'Sign out')}</button>
      </div>
    </Modal>}
  </div>;
}
