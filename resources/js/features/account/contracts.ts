import { z } from 'zod';
import { id } from '../../shared/api';
import { minor } from '../catalog/contracts';
export const address=z.object({id,line1:z.string(),line2:z.string().nullable(),city:z.string(),region:z.string(),postal_code:z.string(),country:z.string()});
export const order=z.object({id,status:z.string(),currency:z.string(),total_minor:minor.nullable(),total:z.union([z.string(),z.number(),z.null()]),shipping_address:z.string().nullable(),orderItems:z.array(z.object({id,product_title:z.string(),quantity:z.number(),unit_price_minor:minor.nullable()})).optional()});
export const paymentStatus=z.object({status:z.string(),payment_status:z.string(),fulfillment_status:z.string().nullable().optional(),fulfilled_at:z.string().nullable().optional(),environment:z.string(),refunds:z.array(z.object({reference:z.string(),amount_minor:minor,currency:z.string(),status:z.string()}))});
export function formatTotal(o:z.infer<typeof order>) {return o.total_minor===null?'Legacy/unverified amount':new Intl.NumberFormat('en',{style:'currency',currency:o.currency}).format(o.total_minor/100);}
