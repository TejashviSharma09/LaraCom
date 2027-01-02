import { z } from 'zod';
import { id } from '../../shared/api';
export const localeSchema = z.enum(['en','hi','fr']);
export type Locale = z.infer<typeof localeSchema>;
export const minor = z.number().int().nonnegative().max(Number.MAX_SAFE_INTEGER);
export const currency = z.literal('USD'); // current backend supports only USD
export const taxonomy = z.object({ id, name: z.string(), slug: z.string() });
export const variant = z.object({ id, sku: z.string(), price_minor: minor, currency, availability: z.string(), active:z.boolean().optional(), option_ids: z.array(id) });
export const product = z.object({
  id, title: z.string(), description: z.string(), image: z.string(), price: z.union([z.string(), z.number()]),
  variants: z.array(variant).optional(), media: z.array(z.object({id,url:z.string(),position:z.number()})).optional(),
  brand: taxonomy.nullable().optional(), categories: z.array(taxonomy).optional(), status: z.string().optional()
});
export const pageMeta = z.object({current_page: id, last_page:id});
export const page = <T extends z.ZodType>(item:T) => z.object({data:z.array(item),meta:pageMeta});
export const rawPage = <T extends z.ZodType>(item:T) => z.object({data:z.array(item),current_page:id,last_page:id});
export const cartItem = z.object({variant_id:id,quantity:z.number().int().min(1).max(20)});
export const adjustment = z.object({variant_id:id,requested:minor,accepted:minor});
export const cart = z.object({data:z.object({items:z.array(cartItem)}),merge_adjustments:z.array(adjustment)});
export const quote = z.object({
  currency, total_minor:minor, items:z.array(z.object({variant_id:id,product_id:id,title:z.string(),sku:z.string().nullable(),quantity:minor,unit_price_minor:minor,total_minor:minor})),
  subtotal_minor:minor.optional(), tax_minor:minor.optional(), shipping_minor:minor.optional(), discount_minor:minor.optional(), payable:z.literal(false).optional()
});
export type CartItem = z.infer<typeof cartItem>;
export type Quote = z.infer<typeof quote>;
export function money(value:number, locale:Locale='en') { return new Intl.NumberFormat(locale,{style:'currency',currency:'USD'}).format(value/100); }
export function safeImage(value:string):string|undefined {
  if (value.startsWith('/storage/') && !value.startsWith('//')) return value;
  try { const url=new URL(value); return url.protocol==='https:' && !url.username && !url.password ? url.href : undefined; } catch { return undefined; }
}
