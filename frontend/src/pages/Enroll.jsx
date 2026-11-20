import { t } from "../lib/i18n";
import { Link, useNavigate, useSearchParams } from 'react-router-dom';
import { useAuth } from '../lib/auth';
import { Brand } from '../components/Layout';
import EnrollmentWizard from '../components/EnrollmentWizard';
import '../components/Enrollment.css';
const MODE = {
  customer: 'customer',
  agent: 'agent',
  manager: 'manager',
  admin: 'admin',
  superadmin: 'admin'
};
export default function Enroll({
  publicPage
}) {
  const {
    user,
    adopt
  } = useAuth();
  const nav = useNavigate();
  const [params] = useSearchParams();
  const mode = publicPage ? 'public' : MODE[user.role];
  const done = res => {
    if (publicPage) {
      adopt(res.token, res.user);
      nav('/member');
      return;
    }
    nav(mode === 'customer' ? '/member' : mode === 'agent' ? '/agent' : '/staff/payments');
  };
  const title = {
    public: 'Become a member',
    customer: 'Add a plan',
    agent: 'Enroll a client',
    manager: 'Walk-in enrollment',
    admin: 'Enroll a client'
  }[mode];
  const body = <div className="enrollment-content">
      <p className="label enrollment-eyebrow">{t("Membership application")}</p>
      <h1 className="font-display enrollment-title" data-testid="enroll-page-title">{t(title)}</h1>
      <p className="enrollment-intro">{t("Choose your plan, add your details, and review your membership before submitting. Fields marked * are required.")}</p>
      <EnrollmentWizard mode={mode} initialPlanId={publicPage ? params.get('plan') : null} branchId={['agent', 'manager'].includes(mode) ? user.branch_id : null} onDone={done} />
    </div>;
  if (!publicPage) return body;
  return <div className="enrollment-public">
      <header className="enrollment-public-header"><Link to="/welcome" aria-label="Samaritan home"><Brand /></Link><nav aria-label="Enrollment navigation"><Link to="/welcome">{t("Back to home")}</Link><Link to="/login" className="enrollment-signin" data-testid="enroll-signin-link">{t("Already a member? Sign in")}</Link></nav></header>
      {body}
    </div>;
}
