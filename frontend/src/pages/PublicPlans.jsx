import { t } from "../lib/i18n";
import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, peso } from '../lib/api';
import { Brand } from '../components/Layout';
export default function PublicPlans() {
  const [plans, setPlans] = useState([]),
    [error, setError] = useState('');
  useEffect(() => {
    api('/public/plans').then(setPlans).catch(e => setError(e.message));
  }, []);
  return <main className="max-w-6xl mx-auto p-6 md:p-10"><Brand /><h1 className="font-display text-4xl my-6">{t("Compare memorial plans")}</h1><p>{error}</p><div className="grid md:grid-cols-3 gap-5">{plans.map(p => <article className="card p-6" key={p.id}><h2 className="font-display text-2xl">{p.name}</h2><p className="my-3">{peso(p.monthly_amount)} / month · {p.duration_months}{t("months")}</p><p>{t("Total installment price:")}{peso(p.monthly_amount * p.duration_months)}</p><p className="my-4 whitespace-pre-line">{p.description}</p><Link className="btn-ink" to="/enroll">{t("Choose a plan")}</Link></article>)}</div><Link className="btn-ghost mt-6" to="/login">{t("Sign in")}</Link></main>;
}
