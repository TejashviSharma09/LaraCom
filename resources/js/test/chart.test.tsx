import {describe,it,expect,vi} from 'vitest';
import {render} from '@testing-library/react';
const mock=vi.hoisted(()=>({generate:vi.fn(),load:vi.fn(),categories:vi.fn(),destroy:vi.fn(),resize:vi.fn()}));
vi.mock('c3',()=>({default:{generate:mock.generate}}));
import {SeriesChart} from '../features/admin/Analytics';
describe('C3 lifecycle',()=>{
  it('updates existing chart and destroys on unmount',()=>{
    mock.generate.mockReturnValue({load:mock.load,categories:mock.categories,destroy:mock.destroy,resize:mock.resize});
    const {rerender,unmount}=render(<SeriesChart labels={['A']} columns={ [['Orders',1]] }/>);
    expect(mock.generate).toHaveBeenCalledTimes(1);
    rerender(<SeriesChart labels={['B']} columns={ [['Orders',2]] }/>);
    expect(mock.generate).toHaveBeenCalledTimes(1);
    expect(mock.categories).toHaveBeenLastCalledWith(['B']);
    expect(mock.load).toHaveBeenLastCalledWith({columns:[['Orders',2]]});
    unmount();expect(mock.destroy).toHaveBeenCalledTimes(1);
  });
});
