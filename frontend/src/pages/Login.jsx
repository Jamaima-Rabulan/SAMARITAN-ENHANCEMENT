import { LiveInput, LiveForm } from '../components/LiveFields';
import PasswordInput from '../components/PasswordInput';
import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { toast } from 'sonner';
import { MessageCircleHeart, X } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import { api } from '../lib/api';
import { homeFor, useAuth } from '../lib/auth';
import { Brand } from '../components/Layout';
import ChatPanel from '../components/ChatPanel';
import { FieldError } from '../components/EnrollFields';
import { R, isContact } from '../lib/validate';
const DEMO = [
  ['Member', 'demo.new@example.com'],
  ['Superadmin', 'superadmin@samaritan.com'],
  ['Manager', 'manager.bongabong@samaritan.com'],
  ['Agent', 'agent1.bongabong@samaritan.com'],
];
function PublicChat({
  onClose
}) {
  const [sid, setSid] = useState(null);
  useEffect(() => {
    api('/public/chat/sessions', {
      method: 'POST'
    }).then(d => setSid(d.session_id)).catch(() => toast.error('Chat is unavailable right now.'));
  }, []);
  return <div className="fixed inset-x-3 bottom-3 md:inset-auto md:left-6 md:bottom-6 md:w-[400px] h-[560px] card !bg-ivory flex flex-col overflow-hidden shadow-2xl z-50 animate-rise" data-testid="public-chat-widget">
      <div className="flex items-center justify-between bg-ink text-ivory px-4 py-3">
        <div><div className="font-display">{t("Ask Samaritan AI")}</div><div className="text-[11px] text-ivory/60">{t("General questions \xB7 no account needed")}</div></div>
        <button onClick={onClose} data-testid="public-chat-close" aria-label={t("Close")}><X size={18} /></button>
      </div>
      <ChatPanel publicMode sessionId={sid} className="flex-1" greeting={{
      title: 'Magandang araw!',
      body: 'Ask about our plans, benefits, or what to do when a loved one passes. For your balance, please sign in.'
    }} suggestions={['Anong mga plan ang meron kayo?', 'What papers are needed for a claim?', 'How does the late penalty work?']} />
    </div>;
}
export default function Login() {
  const {
    login,
    adopt
  } = useAuth();
  const [challenge, setChallenge] = useState(null);
  const [code, setCode] = useState('');
  const [recovery, setRecovery] = useState(null);
  const [pending, setPending] = useState(null);
  const nav = useNavigate();
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState(false);
  const [chat, setChat] = useState(false);
  const [touched, setTouched] = useState({});
  const errs = {
    email: !email.trim() ? 'Email or phone number is required.' : isContact(email) ? '' : 'Enter a valid email address or Philippine mobile number.',
    password: R.required('Password')(password)
  };
  const submit = async e => {
    e.preventDefault();
    setTouched({
      email: true,
      password: true
    });
    if (errs.email || errs.password) return;
    setBusy(true);
    try {
      const u = await login(email, password);
      if (u.requires_2fa) {
        setChallenge(u);
        return;
      }
      nav(homeFor(u.role), {
        replace: true
      });
    } catch (err) {
      toast.error(err.message);
    } finally {
      setBusy(false);
    }
  };
  const verify = async e => {
    e.preventDefault();
    setBusy(true);
    try {
      const d = await api('/auth/two-factor', {
        method: 'POST',
        body: {
          challenge: challenge.challenge,
          code
        }
      });
      if (d.recovery_codes?.length) {
        setRecovery(d.recovery_codes);
        setPending(d);
      } else {
        adopt(d.token, d.user);
        nav(homeFor(d.user.role));
      }
    } catch (e) {
      toast.error(e.message);
    } finally {
      setBusy(false);
    }
  };
  if (recovery) return <div className="max-w-xl mx-auto p-8"><h1 className="font-display text-3xl">{t("Save your recovery codes")}</h1><p className="my-4">{t("Keep these somewhere safe. Each code works once if you lose your authenticator.")}</p><pre className="card p-5 whitespace-pre-wrap">{recovery.join('\n')}</pre><button className="btn-ink mt-5" onClick={() => {
      adopt(pending.token, pending.user);
      nav(homeFor(pending.user.role));
    }}>{t("I saved my codes \u2014 continue")}</button></div>;
  if (challenge) return <LiveForm onSubmit={verify} className="max-w-md mx-auto p-8 space-y-5"><h1 className="font-display text-3xl">{challenge.setup_required ? t("Set up your authenticator") : t("Authentication code")}</h1>
    {challenge.setup_required && <><p>{t("Scan this code in your authenticator app, then enter the six-digit code.")}</p><QRCodeSVG value={challenge.otpauth_uri} size={200} /><p className="break-all">{t("Manual key:")}<code>{challenge.secret}</code></p></>}
    <label className="block">{t("Authentication or recovery code")}<LiveInput autoFocus autoComplete="one-time-code" className="input mt-2" required value={code} onChange={e => setCode(e.target.value.trim())} /></label>
    <button className="btn-ink" disabled={busy}>{t("Verify and sign in")}</button><button type="button" className="btn-ghost" onClick={() => {
      setChallenge(null);
      setCode('');
    }}>{t("Back to password")}</button></LiveForm>;
  return <div className="min-h-screen grid lg:grid-cols-[1.1fr_1fr]">
      <section className="bg-ink text-ivory p-8 md:p-14 flex flex-col justify-between relative overflow-hidden">
        <div className="absolute -right-32 -top-32 h-96 w-96 rounded-full border border-brass/30" />
        <div className="absolute -right-10 top-24 h-64 w-64 rounded-full border border-brass/20" />
        <Link to="/welcome" aria-label="Samaritan home"><Brand light /></Link>
        <div className="max-w-lg my-16 animate-rise">
          <p className="label !text-brass mb-5">{t("Pre-need memorial plans \xB7 Oriental Mindoro")}</p>
          <h1 className="font-display text-4xl sm:text-5xl lg:text-6xl leading-[1.05]">{t("Care that answers, any hour.")}</h1>
          <p className="mt-6 text-ivory/70 text-base leading-relaxed">{t("Your plan, payments, and benefits \u2014 now with a personal assistant that knows your account and speaks your language.")}</p>
          <button onClick={() => setChat(true)} className="btn mt-8 bg-brass text-ink hover:bg-brass-soft" data-testid="open-public-chat-button">
            <MessageCircleHeart size={18} />{t("Ask Samaritan AI")}</button>
          <Link to="/welcome#plans" className="btn mt-4 border border-ivory/30">{t("Browse plans")}</Link>
          <a href="/enroll" className="btn mt-8 ml-3 border border-ivory/30 text-ivory hover:bg-ivory/10" data-testid="become-member-link">{t("Become a member")}</a>
        </div>
      </section>

      <section className="flex items-center justify-center p-8">
        <LiveForm onSubmit={submit} className="w-full max-w-sm animate-rise [animation-delay:.1s]" data-testid="login-form">
          <Link to="/welcome" className="inline-flex items-center gap-2 text-sm text-ink-3 hover:text-ink mb-6">← {t("Back to home")}</Link>
          <h2 className="font-display text-3xl">{t("Sign in")}</h2>
          <p className="text-sm text-ink-3 mt-1 mb-8">{t("Members and staff use the same sign-in.")}</p>
          <label className="label" htmlFor="login-identity">{t("Email or phone number")}</label>
          <LiveInput data-live-managed className="input mt-2 mb-5" id="login-identity" type="text" autoComplete="username" autoCapitalize="none" spellCheck={false} value={email} onChange={e => { setEmail(e.target.value); setTouched(x => ({...x,email:true})); }} onBlur={() => setTouched(x => ({
          ...x,
          email: true
        }))} placeholder="Email or 09XXXXXXXXX" data-testid="login-email-input" aria-invalid={!!(touched.email && errs.email)} aria-describedby="login-identity-hint" />
          <p id="login-identity-hint" className="text-xs text-ink-3 -mt-3 mb-4">{t("Use the email or mobile number you registered with.")}</p><div className="-mt-3 mb-4"><FieldError msg={touched.email && errs.email} testid="login-email-error" /></div>
          <label className="label">Password</label>
          <PasswordInput data-live-managed className="input mt-2 mb-7" type="password" value={password} onChange={e => { setPassword(e.target.value); setTouched(x => ({...x,password:true})); }} onBlur={() => setTouched(x => ({
          ...x,
          password: true
        }))} placeholder={t("Your password")} data-testid="login-password-input" aria-invalid={!!(touched.password && errs.password)} aria-label={t("Your password")} />
          <div className="-mt-5 mb-5"><FieldError msg={touched.password && errs.password} testid="login-password-error" /></div>
          <button className="btn-ink w-full !py-3" disabled={busy} data-testid="login-submit-button">{busy ? t("Signing in\u2026") : t("Sign in")}</button>
          <div className="mt-8">
            <div className="flex flex-wrap gap-2">
              {DEMO.map(([r, e]) => <button type="button" key={r} onClick={() => {
              setEmail(e);
              setPassword('Password123!');
            }} data-testid={`demo-login-${r.toLowerCase()}`} className="rounded-full border border-ivory-3 bg-white px-3 py-1.5 text-xs hover:border-brass transition-colors">{r}</button>)}
            </div>
          </div>
        </LiveForm>
      </section>
      {chat && <PublicChat onClose={() => setChat(false)} />}
    </div>;
}
