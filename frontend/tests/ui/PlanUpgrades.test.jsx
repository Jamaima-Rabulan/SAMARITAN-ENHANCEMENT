import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { expect, it, vi } from 'vitest';
import PlanUpgrades from '../../src/pages/PlanUpgrades';
import { api } from '../../src/lib/api';
import { useAuth } from '../../src/lib/auth';

vi.mock('../../src/lib/auth', () => ({useAuth: vi.fn()}));
vi.mock('../../src/lib/api', () => ({api: vi.fn(), peso: amount => `PHP ${amount}`, fmtDate: date => date}));

const request = {
  id: 9,
  member_id: 7,
  membership_number: 'SAM-7',
  current_plan_name: 'Basic',
  target_plan_name: 'Premium',
  current_monthly_amount: 100,
  target_monthly_amount: 200,
  target_duration_months: 60,
  status: 'pending',
};

const mount = () => render(<MemoryRouter initialEntries={['/plan-upgrades?membership=7']}
  future={{v7_startTransition:true,v7_relativeSplatPath:true}}><PlanUpgrades /></MemoryRouter>);

it('lets members request a higher plan and then displays the pending request', async () => {
  useAuth.mockReturnValue({user: {role: 'customer'}});
  const memberships = [{id: 7, plan_id: 1, membership_number: 'SAM-7', plan_name: 'Basic', monthly_amount: 100}];
  let requests = [];
  api.mockImplementation(async (path, options) => {
    if (options?.method === 'POST') {
      requests = [request];
      return {id: request.id};
    }
    if (path === '/public/plans') return [
      {id: 1, name: 'Basic', monthly_amount: 100},
      {id: 2, name: 'Lower', monthly_amount: 50},
      {id: 3, name: 'Premium', monthly_amount: 200, duration_months: 60},
    ];
    return {memberships, requests};
  });
  mount();

  const select = await screen.findByLabelText('Requested plan');
  expect(screen.queryByRole('option', {name: /Lower/})).toBeNull();
  fireEvent.change(select, {target: {value: '3'}});
  fireEvent.click(screen.getByRole('button', {name: 'Submit upgrade request'}));

  await screen.findByText('Pending review');
  expect(api).toHaveBeenCalledWith('/plan-upgrades', {
    method: 'POST', body: {member_id: 7, target_plan_id: 3, reason: null},
  });
  expect(screen.queryByRole('button', {name: 'Submit upgrade request'})).toBeNull();
});

it('lets the administrator send a review response', async () => {
  useAuth.mockReturnValue({user: {role: 'admin'}});
  const requests = [{...request}];
  api.mockImplementation(async (path, options) => {
    if (options?.method === 'PATCH') Object.assign(requests[0], options.body);
    return {requests};
  });
  mount();

  fireEvent.click(await screen.findByRole('button', {name: 'Review request'}));
  fireEvent.change(screen.getByLabelText('Response to member'), {target: {value: 'Please visit the branch.'}});
  fireEvent.click(screen.getByRole('button', {name: 'Save review'}));

  await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull());
  expect(screen.getByText('Reviewed · for follow-up')).toBeTruthy();
  expect(screen.getByText(/Please visit the branch/)).toBeTruthy();
  expect(api).toHaveBeenCalledWith('/plan-upgrades/9', {
    method: 'PATCH', body: {status: 'reviewed', review_note: 'Please visit the branch.'},
  });
});
