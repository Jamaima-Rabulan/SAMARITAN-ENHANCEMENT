import { it, expect, vi } from 'vitest';
import { render, screen, fireEvent, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
const { login } = vi.hoisted(()=>({login:vi.fn(()=>Promise.resolve({role:'customer'}))}));
vi.mock('../../src/lib/auth',()=>({useAuth:()=>({login,adopt:vi.fn()}),homeFor:()=>'/member'}));
vi.mock('../../src/components/ChatPanel',()=>({default:()=>null}));
import Login from '../../src/pages/Login';
it('accepts the registered phone number without browser email rejection',async()=>{
 render(<MemoryRouter future={{v7_startTransition:true,v7_relativeSplatPath:true}}><Login/></MemoryRouter>);
 expect(screen.getByRole('link',{name:'Browse plans'}).getAttribute('href')).toBe('/welcome#plans');
 expect(screen.getByRole('link',{name:/Back to home/}).getAttribute('href')).toBe('/welcome');
 expect(screen.getByRole('link',{name:'Samaritan home'}).getAttribute('href')).toBe('/welcome');
 const identity=screen.getByLabelText('Email or phone number');
 expect(identity.type).toBe('text');
 fireEvent.change(identity,{target:{value:'09777024617'}});
 fireEvent.change(screen.getByTestId('login-password-input'),{target:{value:'TestPassword123!'}});
 fireEvent.submit(screen.getByTestId('login-form'));
 await waitFor(()=>expect(login).toHaveBeenCalledWith('09777024617','TestPassword123!'));
});
