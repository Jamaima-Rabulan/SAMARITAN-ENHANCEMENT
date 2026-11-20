import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent, within } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
vi.mock('../../src/lib/auth', () => ({useAuth: () => ({user:null}),homeFor: () => '/member'}));
vi.mock('../../src/lib/api', () => ({api: vi.fn(path => Promise.resolve(path === '/public/plans' ? [{id:1,name:'Current plan',monthly_amount:150,duration_months:60,description:'Plan terms',burial_assistance_min:30000,burial_assistance_max:50000,image_url:'https://example.com/official.jpg'},{id:2,name:'Short term plan',monthly_amount:200,duration_months:36,description:'Short term details'},{id:3,name:'Senior Care',monthly_amount:200,duration_months:36,description:'Senior terms',is_senior_promo:1}] : path === '/public/branches' ? [{id:1,name:'Main branch',city:'Gloria',contact_phone:'09123456789'}] : [{id:1,title:'Current client offer',description:'Official promo conditions'}])),streamChat: vi.fn(),peso: n => `PHP ${n}`,fmtDate: s => s}));
import { api, streamChat } from '../../src/lib/api';
import Landing from '../../src/pages/Landing';
import Enroll from '../../src/pages/Enroll';
const mount = () => render(<MemoryRouter future={{v7_startTransition:true,v7_relativeSplatPath:true}}><Landing/></MemoryRouter>);
describe('Public landing page', () => {
  it('carries a budget match into public enrollment without opening an AI session', async () => {
    api.mockClear();
    render(<MemoryRouter future={{v7_startTransition:true,v7_relativeSplatPath:true}}>
      <Routes>
        <Route path="/" element={<Landing />} />
        <Route path="/enroll" element={<Enroll publicPage />} />
      </Routes>
    </MemoryRouter>);
    await screen.findByTestId('public-plan-1');
    fireEvent.click(screen.getByRole('button', {name:'Help me choose a plan'}));
    const dialog = within(screen.getByRole('dialog'));
    fireEvent.change(dialog.getByLabelText('Monthly budget (₱)'), {target:{value:'150'}});
    expect(dialog.getByText('1 plan within your monthly budget.')).toBeTruthy();
    expect(dialog.queryByText('Short term plan')).toBeNull();
    expect(api).not.toHaveBeenCalledWith('/public/chat/sessions', expect.anything());

    fireEvent.click(dialog.getByRole('link', {name:'Select Current plan'}));

    const chosenPlan = await screen.findByTestId('enroll-plan-1');
    expect(chosenPlan.getAttribute('aria-pressed')).toBe('true');
    expect(screen.getByTestId('enroll-plan-summary').textContent).toContain('PHP 9000');
    fireEvent.click(screen.getByRole('button', {name:'Help me choose a plan'}));
    const enrollmentDialog = within(screen.getByRole('dialog'));
    fireEvent.change(enrollmentDialog.getByLabelText('Monthly budget (₱)'), {target:{value:'200'}});
    fireEvent.click(enrollmentDialog.getByRole('button', {name:'Select Short term plan'}));
    expect(screen.getByTestId('enroll-plan-2').getAttribute('aria-pressed')).toBe('true');
  });

  it('opens guest AI chat and sends a plan question on the public endpoint', async () => {
    mount();
    await screen.findByTestId('public-plan-1');
    api.mockResolvedValueOnce({session_id:'guest-session'}).mockResolvedValueOnce([]);
    streamChat.mockImplementationOnce(async (path, question, onEvent) => {
      onEvent({type:'delta', text:'Current plan is PHP 150 per month.'});
    });
    const scroll = Element.prototype.scrollIntoView;
    Element.prototype.scrollIntoView = vi.fn();
    try {
      fireEvent.click(screen.getByRole('button', {name:'Help me choose a plan'}));
      const dialog = within(screen.getByRole('dialog'));
      fireEvent.click(dialog.getByRole('button', {name:'Ask Samaritan AI'}));
      fireEvent.click(await dialog.findByRole('button', {name:'Which plan has the lowest monthly payment?'}));
      expect(await dialog.findByText('Current plan is PHP 150 per month.')).toBeTruthy();
      expect(streamChat).toHaveBeenCalledWith('/public/chat/sessions/guest-session/message',
        'Which plan has the lowest monthly payment?', expect.any(Function), expect.any(AbortSignal));
    } finally {
      Element.prototype.scrollIntoView = scroll;
    }
  });

  it('uses published rates immediately for a budget question and ends loading on a timeout', async () => {
    mount();
    await screen.findByTestId('public-plan-1');
    api.mockResolvedValueOnce({session_id:'budget-session'}).mockResolvedValueOnce([]);
    streamChat.mockClear();
    streamChat.mockRejectedValueOnce(new DOMException('Timed out', 'TimeoutError'));
    const scroll = Element.prototype.scrollIntoView;
    Element.prototype.scrollIntoView = vi.fn();
    try {
      fireEvent.click(screen.getByRole('button', {name:'Help me choose a plan'}));
      const dialog = within(screen.getByRole('dialog'));
      fireEvent.click(dialog.getByRole('button', {name:'Ask Samaritan AI'}));
      const input = await dialog.findByTestId('chat-input');
      fireEvent.change(input, {target:{value:'my budget is only 1,000 a month, what is the best plan for me'}});
      fireEvent.click(dialog.getByRole('button', {name:'Send'}));

      expect(dialog.getByText(/I set your monthly budget to/)).toBeTruthy();
      expect(dialog.getByRole('link', {name:'Select Current plan'})).toBeTruthy();
      expect(streamChat).not.toHaveBeenCalled();

      fireEvent.change(input, {target:{value:'What are the plan benefits?'}});
      fireEvent.click(dialog.getByRole('button', {name:'Send'}));
      expect(await dialog.findByText(/AI chat is taking too long/)).toBeTruthy();
      expect(dialog.queryByTestId('chat-typing')).toBeNull();
    } finally {
      Element.prototype.scrollIntoView = scroll;
    }
  });

  it('keeps the budget results visible if guest chat cannot start', async () => {
    mount();
    await screen.findByTestId('public-plan-1');
    api.mockRejectedValueOnce(new Error('offline'));
    fireEvent.click(screen.getByRole('button', {name:'Help me choose a plan'}));
    const dialog = within(screen.getByRole('dialog'));
    fireEvent.change(dialog.getByLabelText('Monthly budget (₱)'), {target:{value:'150'}});
    fireEvent.click(dialog.getByRole('button', {name:'Ask Samaritan AI'}));
    expect(await dialog.findByRole('alert')).toBeTruthy();
    expect(dialog.getByRole('link', {name:'Select Current plan'})).toBeTruthy();
  });

  it('shows live plans, promotions, branch contact and enrollment without login', async () => {
    mount();
    expect((await screen.findAllByText('Current plan')).length).toBeGreaterThan(0);
    expect(await screen.findByText('Current client offer')).toBeTruthy();
    expect(screen.getByText('Official promo conditions')).toBeTruthy();
    expect(screen.getAllByRole('link', {name:'Sign in'})[0].getAttribute('href')).toBe('/login');
    expect(screen.getAllByRole('link', {name:/Choose a plan/})[0].getAttribute('href')).toBe('/enroll');
    expect(screen.getByRole('link',{name:/09123456789/}).getAttribute('href')).toBe('tel:09123456789');
    expect(screen.getByTestId('senior-promo-3')).toBeTruthy();
    expect(screen.queryByTestId('public-plan-3')).toBeNull();
    expect(within(screen.getByRole('table')).getByText('Senior Care')).toBeTruthy();
  });
  it('filters cards, opens real plan details and falls back when a plan photo fails', async () => {
    mount();
    const card = await screen.findByTestId('public-plan-1');
    const photo = within(card).getByRole('img');
    expect(photo.getAttribute('src')).toBe('https://example.com/official.jpg');
    fireEvent.error(photo);
    expect(photo.getAttribute('src')).toBe('/images/flowers.jpg');
    fireEvent.click(within(card).getByRole('button',{name:/View details/}));
    const dialog=screen.getByRole('dialog');
    expect(within(dialog).getByText('Plan terms')).toBeTruthy();
    expect(within(dialog).getByText('PHP 9000')).toBeTruthy();
    fireEvent.click(within(dialog).getByRole('button',{name:'Close'}));
    fireEvent.change(screen.getByRole('combobox'),{target:{value:'36'}});
    expect(screen.queryByTestId('public-plan-1')).toBeNull();
    expect(screen.getByTestId('public-plan-2')).toBeTruthy();
  });
  it('keeps plans available when promotions fail and allows retry of a failed plan request', async () => {
    api.mockImplementationOnce(() => Promise.reject(new Error('offline'))).mockImplementationOnce(() => Promise.reject(new Error('offline'))).mockImplementationOnce(() => Promise.resolve([]));
    mount();
    fireEvent.click(await screen.findByRole('button',{name:'Try again'}));
    expect(await screen.findByTestId('public-plan-1')).toBeTruthy();
  });
});
