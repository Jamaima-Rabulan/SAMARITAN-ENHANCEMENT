import { useState } from 'react';
import { it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { LiveForm,LiveInput,LiveSelect } from '../../src/components/LiveFields';
function Sample({save}) {
 const [email,setEmail]=useState(''),[amount,setAmount]=useState(''),[plan,setPlan]=useState('');
 return <LiveForm onSubmit={event=>{event.preventDefault();save();}} aria-label="Details">
 <label>Email<LiveInput type="email" required value={email} onChange={e=>setEmail(e.target.value)}/></label>
 <label>Amount<LiveInput type="number" required min={1} step="0.01" value={amount} onChange={e=>setAmount(e.target.value)}/></label>
 <label>Plan<LiveSelect required value={plan} onChange={e=>setPlan(e.target.value)}><option value="">Choose</option><option value="1">Plan 1</option></LiveSelect></label>
 <button>Save</button></LiveForm>;
}
it('keeps blank fields quiet initially and shows/clears errors as values change',()=>{
 render(<Sample save={()=>{}}/>);
 expect(screen.queryByText(/required/)).toBeNull();
 const email=screen.getByLabelText('Email');fireEvent.change(email,{target:{value:'wrong'}});
 expect(screen.getByText('Enter a valid email address.')).toBeTruthy();
 expect(email.getAttribute('aria-invalid')).toBe('true');
 expect(email.getAttribute('aria-describedby')).toBeTruthy();
 fireEvent.change(email,{target:{value:'member@example.com'}});
 expect(screen.queryByText('Enter a valid email address.')).toBeNull();
 const amount=screen.getByLabelText('Amount');fireEvent.change(amount,{target:{value:'-2'}});
 expect(screen.getByText('Enter 1 or more.')).toBeTruthy();
 fireEvent.change(amount,{target:{value:'12.50'}});
 expect(screen.queryByText('Enter 1 or more.')).toBeNull();
});
it('reveals required inputs on submit and blocks the action until all values are valid',()=>{
 const save=vi.fn();render(<Sample save={save}/>);
 fireEvent.submit(screen.getByRole('form'));
 expect(save).not.toHaveBeenCalled();expect(screen.getAllByText(/required/)).toHaveLength(3);
 fireEvent.change(screen.getByLabelText(/Email/),{target:{value:'member@example.com'}});
 fireEvent.change(screen.getByLabelText(/Amount/),{target:{value:'50'}});
 fireEvent.change(screen.getByLabelText(/Plan/),{target:{value:'1'}});
 fireEvent.submit(screen.getByRole('form'));expect(save).toHaveBeenCalledOnce();
});
it('validates optional phone, file formats and file size without requiring empty optional fields',()=>{
 render(<><label>Phone<LiveInput type="tel"/></label><label>Photo<LiveInput type="file" accept="image/png"/></label></>);
 fireEvent.blur(screen.getByLabelText('Phone'));expect(screen.queryByText(/mobile number/)).toBeNull();
 fireEvent.change(screen.getByLabelText('Phone'),{target:{value:'123'}});expect(screen.getByText(/valid contact number/)).toBeTruthy();
 fireEvent.change(screen.getByLabelText(/Photo/),{target:{files:[new File(['bad'],'bad.exe',{type:'application/octet-stream'})]}});expect(screen.getByText(/supported formats/)).toBeTruthy();
 fireEvent.change(screen.getByLabelText(/Photo/),{target:{files:[new File([new Uint8Array(6*1024*1024)],'big.png',{type:'image/png'})]}});expect(screen.getByText('File must be 5 MB or smaller.')).toBeTruthy();
 fireEvent.change(screen.getByLabelText(/Photo/),{target:{files:[new File(['png'],'small.png',{type:'image/png'})]}});expect(screen.queryByText('File must be 5 MB or smaller.')).toBeNull();
});
it('updates errors when a related field changes and validates minimum password length',()=>{
 const {rerender}=render(<LiveInput aria-label="End" value="2026-10-01" readOnly validationError="End date must be after the start date."/>);
 fireEvent.blur(screen.getByLabelText('End'));expect(screen.getByText(/End date must/)).toBeTruthy();
 rerender(<LiveInput aria-label="End" value="2026-10-01" readOnly validationError=""/>);expect(screen.queryByText(/End date must/)).toBeNull();
 rerender(<LiveInput key="password" aria-label="Password" type="password" minLength={12}/>);
 fireEvent.change(screen.getByLabelText('Password'),{target:{value:'short'}});expect(screen.getByText('Use at least 12 characters.')).toBeTruthy();
});
