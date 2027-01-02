import { z } from 'zod';
import { minor,currency } from '../catalog/contracts';
export const gateway=z.enum(['stripe','paypal','razorpay']);
export const initSession=z.object({
  reference:z.string(),gateway,status:z.literal('ready'),environment:z.literal('sandbox'),amount_minor:minor,currency,payable:z.literal(false),
  client:z.object({client_secret:z.string().optional(),order_id:z.string().optional(),key:z.string().optional(),paypal_client_id:z.string().optional()})
});
export type PaymentSession=z.infer<typeof initSession>;
export function checkoutKey(userId:number) {
  const storageKey='laracom-checkout-'+userId;
  const cached=sessionStorage.getItem(storageKey);
  if(cached&&z.uuid().safeParse(cached).success)return cached;
  const key=crypto.randomUUID();sessionStorage.setItem(storageKey,key);return key;
}
export function releaseCheckoutKey(userId:number) {sessionStorage.removeItem('laracom-checkout-'+userId);}
