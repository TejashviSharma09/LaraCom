import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError, envelope, get, profileSchema, mutate, ignored } from './api';
export const sessionKey = ['session'] as const;
export function useSession() {
  return useQuery({ queryKey: sessionKey, queryFn: async ({ signal }) => {
    try { return (await get(envelope(profileSchema), '/api/v1/user', signal)).data; }
    catch (error) { if (error instanceof ApiError && error.status === 401) return null; throw error; }
  }, retry: false, staleTime: 0, refetchOnWindowFocus: true });
}
export function useSessionActions() {
  const cache = useQueryClient();
  async function reset() {
    await cache.cancelQueries();
    cache.clear();
    await cache.invalidateQueries({ queryKey: sessionKey });
  }
  return {
    async login(email: string, password: string) { await mutate(ignored,'post','/api/v1/login',{email,password}); await reset(); },
    async logout() { await mutate(ignored,'post','/api/v1/logout'); await reset(); },
    reset
  };
}
