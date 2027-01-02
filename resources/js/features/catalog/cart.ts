import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { envelope, get, mutate } from '../../shared/api';
import { cart, quote } from './contracts';
import { useSession } from '../../shared/session';
const cartKey = ['cart'] as const;
export function useCart() {
  const session=useSession(); const key=[...cartKey,session.data?.id??'guest'];
  return useQuery({queryKey:key,enabled:session.isSuccess,queryFn:({signal})=>get(cart,'/api/v1/cart',signal),staleTime:0});
}
export function useCartChange() {
  const cache=useQueryClient(), session=useSession();
  return useMutation({mutationFn:({variant,quantity}:{variant:number;quantity:number})=>quantity===0
    ? mutate(cart,'delete','/api/v1/cart/items/'+variant)
    : mutate(cart,'put','/api/v1/cart/items/'+variant,{quantity}),
    onSuccess: async data=> { await cache.cancelQueries({queryKey:cartKey}); cache.setQueryData([...cartKey,session.data?.id??'guest'],data); }});
}
export function useCartQuote() {
  return useMutation({mutationFn:(shipping_method:string)=>mutate(envelope(quote),'post','/api/v1/cart/quote',{shipping_method})});
}
