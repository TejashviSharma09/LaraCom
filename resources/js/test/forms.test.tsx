import {describe,it,expect,vi} from 'vitest';
import {render,screen,waitFor} from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import {MemoryRouter} from 'react-router-dom';
import {SignIn} from '../features/auth/Auth';
import {AsyncForm} from '../shared/forms';
import {ApiError} from '../shared/api';
describe('form UX',()=>{
  it('shows accessible client validation without requesting login',async()=>{
    render(<MemoryRouter><SignIn/></MemoryRouter>);
    await userEvent.click(screen.getByRole('button',{name:'Sign in'}));
    expect(await screen.findAllByRole('alert')).not.toHaveLength(0);
  });
  it('prevents duplicate submission while loading and surfaces field errors',async()=>{
    let reject!: (error:unknown)=>void;
    const action=vi.fn(()=>new Promise<void>((_,r)=>{reject=r;}));
    render(<AsyncForm action={action}><label>Email<input name="email" defaultValue="bad"/></label></AsyncForm>);
    await userEvent.click(screen.getByRole('button',{name:'Save'}));
    expect(screen.getByRole('button',{name:'Working…'})).toBeDisabled();
    reject(new ApiError(422,'Invalid fields',{email:['Invalid email']}));
    expect(await screen.findByRole('alert')).toHaveTextContent('Invalid email');
    await waitFor(()=>expect(screen.getByRole('button',{name:'Save'})).toBeEnabled());
    expect(action).toHaveBeenCalledTimes(1);
  });
});
