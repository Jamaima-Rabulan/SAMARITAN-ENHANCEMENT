import { describe, it, expect, vi } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import PasswordInput from '../../src/components/PasswordInput';
describe('Password visibility', () => {
  it('starts hidden and toggles without changing the value or submitting the form', () => {
    const submit = vi.fn(event => event.preventDefault());
    render(<form onSubmit={submit}><label>Password<PasswordInput defaultValue="keep-this-value"/></label></form>);
    const input = screen.getByLabelText('Password');
    expect(input.type).toBe('password');
    fireEvent.click(screen.getByRole('button', { name: 'Show password' }));
    expect(input.type).toBe('text'); expect(input.value).toBe('keep-this-value');
    expect(submit).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Hide password' }));
    expect(input.type).toBe('password'); expect(input.value).toBe('keep-this-value');
  });
});
