import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { api, ApiError, buildUrl, setActiveSchool } from './client';
import { adoptSession, queryClient } from './queryClient';
import type { Me } from './types';

const answer = (status: number, body: unknown) => new Response(body === null ? null : JSON.stringify(body), { status });
const fetchMock = vi.fn<typeof fetch>();
const me = (school: number | null) => ({ user: { id: 1 }, active_school: school === null ? null : { school: { id: school }, support_expires_at: null } }) as unknown as Me;

beforeEach(() => { vi.stubGlobal('fetch', fetchMock); fetchMock.mockReset(); });
afterEach(() => { setActiveSchool(null); queryClient.clear(); });

it('names the school this tab shows on school requests only', () => {
  setActiveSchool(7);
  expect(buildUrl('/members', { q: 'asha', page: undefined, sort: '' })).toBe('/api/v1/members?q=asha&school_id=7');
  expect(buildUrl('/school/profile')).toBe('/api/v1/school/profile?school_id=7');
  expect(buildUrl('/classes?filter[session]=3')).toBe('/api/v1/classes?filter[session]=3&school_id=7');
  expect(buildUrl('/platform/schools')).toBe('/api/v1/platform/schools');
  expect(buildUrl('/auth/me')).toBe('/api/v1/auth/me');
});

it('marks itself as the web client, which cross-site forms cannot do', async () => {
  fetchMock.mockResolvedValue(answer(204, null));
  await api.post('/auth/logout');
  const headers = fetchMock.mock.calls[0]![1]!.headers as Record<string, string>;
  expect(headers).toMatchObject({ 'X-Client': 'web', 'Accept-Language': 'en' });
  expect(headers).not.toHaveProperty('Authorization');
});

it('turns problem+json into an error with fields and a reference', async () => {
  fetchMock.mockResolvedValue(answer(422, { code: 'validation', detail: 'Some fields need attention.', errors: { email: ['Taken.'] }, correlation_id: 'abc' }));
  const error = await api.post('/invitations', {}).catch((caught: unknown) => caught) as ApiError;
  expect(error).toBeInstanceOf(ApiError);
  expect(error).toMatchObject({ status: 422, code: 'validation', errors: { email: ['Taken.'] }, correlationId: 'abc' });
});

it('explains a lost connection', async () => {
  fetchMock.mockRejectedValue(new TypeError('Failed to fetch'));
  await expect(api.get('/dashboard')).rejects.toMatchObject({ status: 0, code: 'network' });
});

it('forgets one school before showing another', () => {
  adoptSession(me(1));
  queryClient.setQueryData(['/members', {}], { data: ['Sunrise person'] });
  adoptSession(me(1));
  expect(queryClient.getQueryData(['/members', {}])).toBeDefined();
  adoptSession(me(2));
  expect(queryClient.getQueryData(['/members', {}])).toBeUndefined();
  expect(buildUrl('/members')).toContain('school_id=2');
});

it('signs the screen out when the session has ended', async () => {
  queryClient.setQueryData(['me'], me(1));
  fetchMock.mockResolvedValue(answer(401, { code: 'unauthenticated', detail: 'Sign in' }));
  await queryClient.fetchQuery({ queryKey: ['/members'], queryFn: () => api.get('/members') }).catch(() => undefined);
  expect(queryClient.getQueryData(['me'])).toBeNull();
});
