import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
vi.mock('../../src/lib/auth', () => ({useAuth: () => ({user:{id:1,role:'customer',full_name:'Member'},logout:vi.fn()})}));
vi.mock('../../src/lib/api', () => ({api: vi.fn()}));
import Layout, { useUnreadNotifications } from '../../src/components/Layout';
import { api } from '../../src/lib/api';

function DashboardNotices() {
  const notices = useUnreadNotifications();

  return <ul aria-label="Dashboard notifications">{notices.map(notice => <li key={notice.id}>{notice.title}</li>)}</ul>;
}

describe('Sidebar notifications', () => {
  it('hides read notices in both lists and updates the badge after the server succeeds', async () => {
    const notices = [
      {id: 1, title: 'Payment verified', message: 'Your payment was checked.', is_read: false, created_at: '2026-10-30T10:00:00Z'},
      {id: 2, title: 'Older notice', message: 'Already read.', is_read: true, created_at: '2026-10-29T10:00:00Z'},
    ];
    api.mockImplementation(async (path, options) => {
      if (path === '/notifications/1/read' && options?.method === 'POST') {
        notices[0].is_read = true;
        return {ok: true};
      }
      if (path === '/notifications/unread-count') return {count: notices[0].is_read ? 0 : 1};
      return notices.map(notice => ({...notice}));
    });
    render(<MemoryRouter future={{v7_startTransition:true,v7_relativeSplatPath:true}}><Layout><DashboardNotices /></Layout></MemoryRouter>);
    expect((await screen.findByTestId('notifications-unread-badge')).textContent).toBe('1');
    expect(screen.getByTestId('sidebar-notifications').closest('nav')).toBeNull();
    expect(screen.getByTestId('sidebar-topbar').contains(screen.getByTestId('sidebar-notifications'))).toBe(true);
    expect(screen.getByTestId('sidebar-notifications-menu')).toBeTruthy();
    fireEvent.click(screen.getByTestId('sidebar-notifications'));
    const panel = within(screen.getByTestId('notifications-panel'));
    const dashboard = within(screen.getByRole('list', {name: 'Dashboard notifications'}));
    expect(panel.getByText('Your payment was checked.')).toBeTruthy();
    expect(dashboard.getByText('Payment verified')).toBeTruthy();
    expect(screen.queryByText('Older notice')).toBeNull();

    fireEvent.click(panel.getByRole('button', {name: 'Mark read'}));

    await waitFor(() => expect(screen.queryByTestId('notifications-unread-badge')).toBeNull());
    expect(panel.queryByText('Payment verified')).toBeNull();
    expect(dashboard.queryByText('Payment verified')).toBeNull();
    expect(panel.getByText('No notifications.')).toBeTruthy();
  });
});
