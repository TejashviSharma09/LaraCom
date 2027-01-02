import axios from 'axios';
import { z } from 'zod';

export class ApiError extends Error {
  constructor(public status: number, message: string, public fields: Record<string, string[]> = {}) {
    super(message); this.name = 'ApiError';
  }
}
const errorSchema = z.object({ message: z.string().optional(), errors: z.record(z.string(), z.array(z.string())).optional() });
export function normalizeError(error: unknown): ApiError {
  if (error instanceof ApiError) return error;
  if (!axios.isAxiosError(error)) return new ApiError(0, 'Unexpected response. Please retry.');
  const status = error.response?.status ?? 0;
  const result = errorSchema.safeParse(error.response?.data);
  const message = status === 401 ? 'Sign in to continue.' : status === 419 ? 'Session expired. Refresh and try again.'
    : status === 403 ? 'This action is not permitted.' : status === 429 ? 'Too many requests. Try again later.'
    : status >= 500 || status === 0 ? 'Service unavailable. Check status before retrying a mutation.'
    : result.success ? result.data.message ?? 'Request failed.' : 'Request failed.';
  return new ApiError(status, message, result.success ? result.data.errors ?? {} : {});
}
export const http = axios.create({
  baseURL: '/', timeout: 15000, withCredentials: true, withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
});
export const envelope = <T extends z.ZodType>(data: T) => z.object({ data });
export const id = z.number().int().positive();
export const permission = z.string();
export const profileSchema = z.object({
  id, first_name: z.string(), last_name: z.string(), email: z.string(),
  email_verified_at: z.string().nullable(), is_administrator: z.boolean(), can_access_admin: z.boolean(),
  permissions: z.array(permission), locale: z.enum(['en','hi','fr']).optional()
});
export type Profile = z.infer<typeof profileSchema>;
export function can(user: Profile | null | undefined, action: string) {
  return Boolean(user && (user.is_administrator || user.permissions.includes(action)));
}
type Method = 'get' | 'post' | 'put' | 'patch' | 'delete';
export async function request<T extends z.ZodType>(schema: T, method: Method, path: string, data?: unknown, signal?: AbortSignal): Promise<z.infer<T>> {
  if (!path.startsWith('/api/v1/') || path.startsWith('//')) throw new ApiError(0, 'Invalid API path.');
  try {
    if (method !== 'get') await http.get('/sanctum/csrf-cookie', { signal });
    const response = await http.request<unknown>({ method, url: path, data, signal });
    const parsed = schema.safeParse(response.data);
    if (!parsed.success) throw new ApiError(0, 'Unexpected API response. Please refresh.');
    return parsed.data;
  } catch (error) {
    if (axios.isCancel(error)) throw error;
    throw normalizeError(error);
  }
}
export const get = <T extends z.ZodType>(schema: T, path: string, signal?: AbortSignal) => request(schema, 'get', path, undefined, signal);
export const mutate = <T extends z.ZodType>(schema: T, method: Exclude<Method,'get'>, path: string, data?: unknown) => request(schema, method, path, data);
export const ignored = z.unknown();
