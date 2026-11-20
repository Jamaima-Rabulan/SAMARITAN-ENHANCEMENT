import { fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { expect, it, vi } from 'vitest';
import MemberDashboard from '../../src/pages/MemberDashboard';

vi.mock('../../src/lib/auth', () => ({ useAuth: () => ({ user: { first_name: 'Juan' } }) }));
vi.mock('../../src/lib/useChatSessions', () => ({ useChatSessions: () => ({ active: null }) }));
vi.mock('../../src/components/ChatPanel', () => ({ default: () => null }));
vi.mock('../../src/components/Layout', () => ({ useUnreadNotifications: () => [] }));
vi.mock('../../src/components/Charts', () => ({ Charts: () => null }));
vi.mock('../../src/lib/api', () => ({
  fmtDate: date => date,
  peso: amount => `PHP ${Number(amount || 0).toFixed(2)}`,
  api: vi.fn(async path => {
    if (path !== '/member/dashboard') return null;
    return {
      account: {
        member_id: 1, status: 'inactive', plan: 'Standard Plan', monthly_amount: 250,
        duration_months: 60, months_paid: 35, total_paid: 8800, total_amount: 15000,
        burial_assistance_range: [50000, 80000], balance_including_penalty: 6200,
        overdue_amount: 450, overdue_months: 2, next_due_date: '2026-01-01', next_due_amount: 200,
        unpaid_penalty_total: 100, cleared_penalty_total: 500, activation_fee_due: 100, amount_to_reactivate: 650,
        overdue_installments: [
          { month_number: 36, due_date: '2026-01-01', expected_amount: 250, paid_amount: 50, remaining_amount: 200 },
          { month_number: 37, due_date: '2026-02-01', expected_amount: 250, paid_amount: 0, remaining_amount: 250 },
        ],
      },
      payments: [], ai_drafts: [],
    };
  }),
}));

it('distinguishes the plan balance from the reactivation sum and shows partial installments', async () => {
  render(<MemoryRouter future={{v7_startTransition:true,v7_relativeSplatPath:true}}><MemberDashboard /></MemoryRouter>);
  expect((await screen.findByTestId('stat-balance')).textContent).toContain('PHP 6200.00');
  expect(screen.getByTestId('member-monthly-due').textContent).toContain('Regular monthly due PHP 250.00');
  expect(screen.getByTestId('stat-overdue').textContent).toContain('PHP 450.00');
  expect(screen.getByTestId('stat-penalty').textContent).toContain('PHP 100.00');
  expect(screen.getByTestId('cleared-penalty-total').textContent).toContain('PHP 500.00');
  expect(screen.getByTestId('reactivate-amount').textContent).toBe('PHP 650.00');
  expect(screen.getByTestId('stat-next-due').textContent).toContain('PHP 200.00 remaining');
  expect(screen.getByTestId('reactivate-formula').textContent).toContain('PHP 450.00 + PHP 100.00 + PHP 100.00 = PHP 650.00');

  fireEvent.click(screen.getByText('See overdue installments by month'));
  const table = screen.getByRole('table', { name: 'Overdue installment computation by month' });
  const firstInstallment = within(table).getByRole('row', { name: /2026-01-01/ });
  expect(within(firstInstallment).getAllByRole('cell').map(cell => cell.textContent))
    .toEqual(['2026-01-01', 'PHP 250.00', 'PHP 50.00', 'PHP 200.00']);
});
