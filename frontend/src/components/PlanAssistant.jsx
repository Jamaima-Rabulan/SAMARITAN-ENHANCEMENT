
import { lazy, Suspense, useId, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { Sparkles } from 'lucide-react';
import { api, peso } from '../lib/api';
import { t } from '../lib/i18n';
import Modal from './Modal';

const ChatPanel = lazy(() => import('./ChatPanel'));

const monthlyBudget = /(?<![\w,.+-])(?:₱\s*|PHP\s*)?(\d{1,3}(?:,\d{3})+|\d+)(?:\.(\d{1,2}))?\s*(?:pesos?\s*)?(?:a month|per month|monthly|every month|kada buwan|bawat buwan|sa isang buwan|\/\s*month)\b/i;

const budgetIntent = /\b(?:budget|badyet|afford|kaya kong bayaran)\b/i;

export default function PlanAssistant({ plans, onPick }) {
  const [open, setOpen] = useState(false);
  const [budget, setBudget] = useState('');
  const [sessionId, setSessionId] = useState(null);
  const [chatStatus, setChatStatus] = useState('idle');
  const startingChat = useRef(false);
  const budgetId = useId();

  const limit = Number(budget);
  const hasBudget =
    budget.trim() !== '' &&
    Number.isFinite(limit) &&
    limit >= 0;

  const matches = hasBudget
    ? plans
        .filter(plan => Number(plan.monthly_amount) <= limit)
        .sort(
          (a, b) =>
            Number(a.monthly_amount) - Number(b.monthly_amount)
        )
    : [];

  const answerBudgetQuestion = question => {
    if (!budgetIntent.test(question)) return null;

    const amount = question.match(monthlyBudget);
    if (!amount) return null;

    const limit = Number(
      amount[1].replaceAll(',', '') +
        (amount[2] ? `.${amount[2]}` : '')
    );

    if (!Number.isFinite(limit)) return null;

    setBudget(String(limit));

    const filipino = /\b(?:badyet|buwan|ano|kong)\b/i.test(question);

    return filipino
      ? `Inilagay ko ang ${peso(limit)} bilang buwanang badyet. Tingnan ang seksyong mga planong pasok sa badyet sa itaas upang maikumpara ang mga presyo at termino ng pagbabayad.`
      : `I set your monthly budget to ${peso(limit)}. See “Plans within budget” above to compare the published rates and payment terms.`;
  };

  const startChat = async () => {
    if (startingChat.current) return;

    startingChat.current = true;
    setChatStatus('loading');

    try {
      const result = await api('/public/chat/sessions', {
        method: 'POST'
      });

      if (!result.session_id) {
        throw new Error('Chat session unavailable');
      }

      setSessionId(result.session_id);
      setChatStatus('ready');
    } catch {
      setChatStatus('error');
    } finally {
      startingChat.current = false;
    }
  };

  return (
    <>
      <button
        type="button"
        className="btn-ink"
        onClick={() => setOpen(true)}
      >
        <Sparkles size={16} aria-hidden="true" />
        {' '}
        {t('Help me choose a plan')}
      </button>

      {open && (
        <Modal
          wide
          title={t('Samaritan AI Plan Assistant')}
          onClose={() => setOpen(false)}
        >
          <p className="text-sm text-ink-3 mb-4">
            {t(
              'Compare plans by budget or ask in English or Filipino. You can use this before registering.'
            )}
          </p>

          <label
            htmlFor={budgetId}
            className="block text-sm font-medium mb-1"
          >
            {t('Monthly budget (₱)')}
          </label>

          <input
            id={budgetId}
            className="input"
            type="number"
            inputMode="decimal"
            min="0"
            step="0.01"
            placeholder={t('e.g. 500')}
            value={budget}
            onChange={event => setBudget(event.target.value)}
          />

          {hasBudget && (
            <section
              className="mt-4 space-y-2"
              aria-label={t('Plans within budget')}
            >
              <h3 className="font-medium">
                {t('Plans within budget')}
              </h3>

              <p
                className="text-sm text-ink-3"
                role="status"
              >
                {matches.length
                  ? `${matches.length} ${
                      matches.length === 1
                        ? t('plan')
                        : t('plans')
                    } ${t('within your monthly budget.')}`
                  : plans.length
                    ? t(
                        'No current plans fit that budget. Try another amount or contact a branch.'
                      )
                    : t(
                        'Plan rates are unavailable right now. Contact a branch for current rates.'
                      )}
              </p>

              {matches.map(plan => (
                <article
                  key={plan.id}
                  className="rounded-xl border border-ivory-3 p-3 flex flex-wrap items-center justify-between gap-2"
                >
                  <div>
                    <h3 className="font-medium">
                      {plan.name}
                    </h3>

                    <p className="text-sm text-ink-3">
                      {peso(plan.monthly_amount)}
                      {' / '}
                      {t('month')}
                      {' · '}
                      {plan.duration_months}
                      {' '}
                      {t('months')}
                    </p>

                    {Number(plan.is_senior_promo) === 1 && (
                      <p className="text-xs text-ink-3">
                        {t(
                          'Senior promo · confirm age eligibility with a branch'
                        )}
                      </p>
                    )}
                  </div>

                  {onPick ? (
                    <button
                      type="button"
                      className="btn-ghost"
                      onClick={() => {
                        onPick(plan);
                        setOpen(false);
                      }}
                    >
                      {t('Select')} {plan.name}
                    </button>
                  ) : (
                    <Link
                      className="btn-ghost"
                      to={`/enroll?plan=${encodeURIComponent(plan.id)}`}
                    >
                      {t('Select')} {plan.name}
                    </Link>
                  )}
                </article>
              ))}
            </section>
          )}

          <div className="mt-5 border-t border-ivory-3 pt-4">
            <p className="text-sm text-ink-3 mb-2">
              {t(
                'Confirm rates, benefits, and eligibility with a branch. Keep personal and payment details out of guest chat.'
              )}
            </p>

            {sessionId ? (
              <Suspense
                fallback={
                  <p role="status">
                    {t('Opening AI chat…')}
                  </p>
                }
              >
                <ChatPanel
                  publicMode
                  sessionId={sessionId}
                  answerLocally={answerBudgetQuestion}
                  requestTimeoutMs={20000}
                  className="h-[360px] rounded-xl border border-ivory-3"
                  greeting={{
                    title: t('Ask about Samaritan plans'),
                    body: t(
                      'I can help compare published plans, monthly rates, and payment terms.'
                    )
                  }}
                  suggestions={[
                    t('Which plan has the lowest monthly payment?'),
                    t('What are your payment terms?')
                  ]}
                />
              </Suspense>
            ) : (
              <button
                type="button"
                className="btn-ghost"
                disabled={chatStatus === 'loading'}
                onClick={startChat}
              >
                {chatStatus === 'loading'
                  ? t('Opening AI chat…')
                  : t('Ask Samaritan AI')}
              </button>
            )}

            {chatStatus === 'error' && (
              <p
                role="alert"
                className="text-sm text-rust"
              >
                {t(
                  'AI chat is unavailable. You can still compare plans by budget or try again.'
                )}
              </p>
            )}

            <Link
              to="/welcome#contact"
              className="btn-ghost mt-2"
              onClick={() => setOpen(false)}
            >
              {t('Contact a branch')}
            </Link>
          </div>
        </Modal>
      )}
    </>
  );
}
