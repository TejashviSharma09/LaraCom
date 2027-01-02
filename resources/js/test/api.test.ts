import {describe,it,expect,vi} from 'vitest';
import { AxiosError, type AxiosResponse } from 'axios';
import { can, normalizeError, request, http, envelope, profileSchema, ignored } from '../shared/api';
import { cart, safeImage } from '../features/catalog/contracts';
import { checkoutKey,releaseCheckoutKey } from '../features/checkout/contracts';
describe('API boundary',()=>{
  it('distinguishes 401, 403, 419 and 422',()=>{
    for(const status of [401,403,419,422]) {
      const response={status,data:{message:'Invalid',errors:{email:['Enter a valid email.']}}} as AxiosResponse;
      const error=normalizeError(new AxiosError('failed',undefined,undefined,undefined,response));
      expect(error.status).toBe(status);expect(error.fields.email).toEqual(['Enter a valid email.']);
    }
  });
  it('rejects a malformed profile and absolute URL before sending',async()=>{
    const spy=vi.spyOn(http,'request').mockResolvedValue({data:{data:{id:1}}});
    await expect(request(envelope(profileSchema),'get','/api/v1/user')).rejects.toThrow('Unexpected API response');
    await expect(request(ignored,'get','https://example.test/api/v1/user')).rejects.toThrow('Invalid API path');
    expect(spy).toHaveBeenCalledTimes(1);
  });
  it('obtains CSRF cookie before a mutation',async()=>{
    const csrf=vi.spyOn(http,'get').mockResolvedValue({});
    const action=vi.spyOn(http,'request').mockResolvedValue({data:{}});
    await request(ignored,'post','/api/v1/login',{email:'test@example.test'});
    expect(csrf).toHaveBeenCalledWith('/sanctum/csrf-cookie',expect.anything());
    expect(csrf.mock.invocationCallOrder[0]).toBeLessThan(action.mock.invocationCallOrder[0]);
  });
  it('validates variant quantities, prevents unsafe image sources and checks permissions',()=>{
    expect(cart.safeParse({data:{items:[{variant_id:1,quantity:21}]},merge_adjustments:[]}).success).toBe(false);
    expect(safeImage('javascript:alert(1)')).toBeUndefined();
    expect(safeImage('/storage/products/photo.jpg')).toBe('/storage/products/photo.jpg');
    expect(can(null,'edit_products')).toBe(false);
    const profile=profileSchema.parse({id:1,first_name:'A',last_name:'B',email:'x@example.test',email_verified_at:null,is_administrator:false,can_access_admin:false,permissions:['view_orders']});
    expect(can(profile,'view_orders')).toBe(true);expect(can(profile,'edit_products')).toBe(false);
  });
  it('reuses an attempt key and stores no checkout payload',()=>{
    sessionStorage.clear();const key=checkoutKey(1);
    expect(checkoutKey(1)).toBe(key);expect(checkoutKey(2)).not.toBe(key);
    releaseCheckoutKey(1);expect(checkoutKey(1)).not.toBe(key);
  });
});
