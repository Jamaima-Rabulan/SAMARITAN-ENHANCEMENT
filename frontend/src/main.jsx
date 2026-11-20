import Landing from './pages/Landing';
import LanguageSwitcher from './components/LanguageSwitcher';
import React, { lazy, Suspense } from 'react';
import ReactDOM from 'react-dom/client';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { Toaster } from 'sonner';
import './index.css';
import { AuthProvider, homeFor, useAuth } from './lib/auth';
import Layout from './components/Layout';
const Services = lazy(() => import('./pages/Services'));
const PlanUpgrades = lazy(() => import('./pages/PlanUpgrades'));
const Transfers = lazy(() => import('./pages/Transfers'));
const Administration = lazy(() => import('./pages/Administration'));
const PublicPlans = lazy(() => import('./pages/PublicPlans'));
const Login = lazy(() => import('./pages/Login'));
const MemberDashboard = lazy(() => import('./pages/MemberDashboard'));
const AssistantPage = lazy(() => import('./pages/AssistantPage'));
const StaffOverview = lazy(() => import('./pages/StaffOverview'));
const Approvals = lazy(() => import('./pages/Approvals'));
const Knowledge = lazy(() => import('./pages/Knowledge'));
const Enroll = lazy(() => import('./pages/Enroll'));
const MemberPay = lazy(() => import('./pages/MemberPay'));
const Payments = lazy(() => import('./pages/Payments'));
const AgentHome = lazy(() => import('./pages/AgentHome'));
const AgentRemit = lazy(() => import('./pages/AgentRemit'));
const Remittances = lazy(() => import('./pages/Remittances'));
const LiveChat = lazy(() => import('./pages/LiveChat'));
const Members = lazy(() => import('./pages/Members'));
const Reports = lazy(() => import('./pages/Reports'));
const Claims = lazy(() => import('./pages/Claims'));
const Certificate = lazy(() => import('./pages/Certificate'));
const VerifyCertificate = lazy(() => import('./pages/VerifyCertificate'));

function Guard({ roles, children }) {
  const { user, ready } = useAuth();
  if (!ready) return <div className="p-10 text-ink-3" data-testid="app-loading">Loading…</div>;
  if (!user) return <Navigate to="/login" replace />;
  if (roles && !roles.includes(user.role)) return <Navigate to={homeFor(user.role)} replace />;
  return <Layout>{children}</Layout>;
}

function Home() {
  const { user, ready } = useAuth();
  if (!ready) return null;
  return user ? <Navigate to={homeFor(user.role)} replace /> : <Landing/>;
}

const STAFF = ['admin', 'superadmin', 'manager'];
const APPROVERS = ['admin', 'superadmin'];

ReactDOM.createRoot(document.getElementById('root')).render(
  <AuthProvider>
    <LanguageSwitcher/>
    <BrowserRouter future={{ v7_startTransition: true, v7_relativeSplatPath: true }}>
      <Toaster position="bottom-right" richColors />
      <Suspense fallback={<div role="status" className="p-10 text-ink-3">Loading…</div>}>
      <Routes>
        <Route path="/" element={<Home />} />
        <Route path="/welcome" element={<Landing/>}/>
        <Route path="/plans" element={<PublicPlans/>}/>
        <Route path="/services" element={<Guard roles={['driver',...STAFF]}><Services/></Guard>}/>
        <Route path="/plan-upgrades" element={<Guard roles={['customer', ...APPROVERS]}><PlanUpgrades /></Guard>} />
        <Route path="/transfers" element={<Guard roles={['customer',...APPROVERS]}><Transfers/></Guard>}/>
        <Route path="/administration" element={<Guard roles={APPROVERS}><Administration/></Guard>}/>
        <Route path="/login" element={<Login />} />
        <Route path="/enroll" element={<Enroll publicPage />} />
        <Route path="/verify/:token" element={<VerifyCertificate />} />
        <Route path="/certificate/:memberId" element={<Guard roles={['customer', 'agent', ...STAFF]}><Certificate /></Guard>} />
        <Route path="/member/claims" element={<Guard roles={['customer']}><Claims /></Guard>} />
        <Route path="/agent/claims" element={<Guard roles={['agent']}><Claims /></Guard>} />
        <Route path="/agent/members" element={<Guard roles={['agent']}><Members /></Guard>} />
        <Route path="/staff/claims" element={<Guard roles={STAFF}><Claims /></Guard>} />
        <Route path="/staff/members" element={<Guard roles={STAFF}><Members /></Guard>} />
        <Route path="/staff/reports" element={<Guard roles={STAFF}><Reports /></Guard>} />
        <Route path="/enroll/new" element={<Guard roles={['customer', 'agent', ...STAFF]}><Enroll /></Guard>} />
        <Route path="/member/pay" element={<Guard roles={['customer']}><MemberPay /></Guard>} />
        <Route path="/member/payments" element={<Guard roles={['customer']}><Payments /></Guard>} />
        <Route path="/agent" element={<Guard roles={['agent']}><AgentHome /></Guard>} />
        <Route path="/agent/remit" element={<Guard roles={['agent']}><AgentRemit /></Guard>} />
        <Route path="/agent/payments" element={<Guard roles={['agent']}><Payments /></Guard>} />
        <Route path="/staff/payments" element={<Guard roles={STAFF}><Payments /></Guard>} />
        <Route path="/staff/remittances" element={<Guard roles={STAFF}><Remittances /></Guard>} />
        <Route path="/staff/livechat" element={<Guard roles={STAFF}><LiveChat /></Guard>} />
        <Route path="/member" element={<Guard roles={['customer']}><MemberDashboard /></Guard>} />
        <Route path="/assistant" element={<Guard><AssistantPage /></Guard>} />
        <Route path="/staff" element={<Guard roles={STAFF}><StaffOverview /></Guard>} />
        <Route path="/staff/approvals" element={<Guard roles={APPROVERS}><Approvals /></Guard>} />
        <Route path="/staff/knowledge" element={<Guard roles={APPROVERS}><Knowledge /></Guard>} />
        <Route path="*" element={<Home />} />
      </Routes>
      </Suspense>
    </BrowserRouter>
  </AuthProvider>,
);
